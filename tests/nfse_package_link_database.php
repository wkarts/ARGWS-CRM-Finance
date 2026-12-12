<?php
declare(strict_types=1);

// Disposable MariaDB, synthetic fiscal documents and a local mail collector.
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../modules/nfse_nacional/tests/sync_queue_database_test.php';

use NfseNacional\{MonthlyDelivery, PackageLinks, PackageQueue};

$GLOBALS['nfseFixtureOptions']['smtp_email'] = 'sender@example.invalid';
$ci = &get_instance();
$ci->load = new class { public function library($name) { verify($name === 'email', 'email library'); } };
$ci->email = new class {
    public function __call($name, $args) { throw new RuntimeException('Only the offline collector may be called'); }
};
function site_url($path) { return 'https://crm.example.invalid/company/' . $path; }
$root = sys_get_temp_dir() . '/finance-nfse-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
define('FCPATH', $root . '/');

try {
    $settings = $model->settings();
    $recipient = '1111111111111111';
    $settings['accounting_recipients'] = [['id' => $recipient, 'name' => 'Contabilidade', 'email' => 'accounting@example.invalid']];
    $settings['package_delivery'] = 'link';
    $settings['package_link_days'] = '60';
    $model->saveSettings($settings);
    $sent = [];
    $delivery = new MonthlyDelivery($model, static fn() => throw new RuntimeException('Unexpected attachment'),
        static function ($addresses, $link) use (&$sent) { $sent[] = $link; });
    $filters = ['month' => '2026-11', 'environment' => '2', 'direction' => 'issued', 'format' => 'both', 'report_type' => 'analytical'];
    $queue = new PackageQueue($model, null, $delivery);
    $job = $queue->enqueueSend($filters, [$recipient]);
    for ($step = 0; $step < 10 && in_array($job['status'], ['national', 'local', 'building', 'sending'], true); ++$step) {
        $queue = new PackageQueue($model, null, $delivery);
        $job = $queue->process($job['id']);
    }
    verify($job['status'] === 'sent' && count($sent) === 1, 'one confirmed link delivery ' . ($job['error'] ?? ''));
    verify(str_starts_with($sent[0]['url'], 'https://crm.example.invalid/company/nfse_nacional/package_download/index/'), 'tenant URL retained');
    $token = basename($sent[0]['url']);
    $link = $db->get('nfse_nacional_package_links')->row_array();
    $history = $db->get('nfse_nacional_accounting_deliveries')->row_array();
    verify($link['token_hash'] === hash('sha256', $token) && !str_contains($link['token_enc'], $token), 'opaque token persisted');
    verify($history['delivery_mode'] === 'link' && $history['link_expires_at'] === $link['expires_at']
        && abs(strtotime($link['expires_at'] . ' UTC') - time() - 60 * 86400) < 60, 'SQL history and expiration match');
    $admin = $queue->downloadComplete($job['id']);
    $archive = implode('', iterator_to_array($admin['chunks']));
    verify(hash('sha256', $archive) === $history['package_sha256'], 'history stores the SHA-256 of the delivered ZIP');
    $GLOBALS['syncLoggedIn'] = false;
    $links = new PackageLinks(new Nfse_nacional_model());
    $public = $links->downloadComplete($token);
    verify($archive === implode('', iterator_to_array($public['chunks'])) && strlen($archive) === (int) $history['package_size'],
        'recipient receives the exact admin archive without login');
    $GLOBALS['syncLoggedIn'] = true;
    $queue->process($job['id']);
    verify(count($sent) === 1 && $db->count_all_results('nfse_nacional_accounting_deliveries') === 1, 'replay never duplicates delivery');
    $db->where('job_id', $job['id'])->update('nfse_nacional_package_links', ['expires_at' => '2000-01-01 00:00:00']);
    $expired = false;
    try { $links->downloadComplete($token); } catch (RuntimeException $e) { $expired = $e->getCode() === 404; }
    verify($expired && $repo->state('2')['last_nsu'] === '3', 'expired link blocked without any change to NSU');
    $db->where('id', $job['id'])->update('nfse_nacional_package_jobs', ['expires_at' => '2000-01-01 00:00:00']);
    $queue->cron();
    verify($db->count_all_results('nfse_nacional_package_links') === 0 && $db->count_all_results('nfse_nacional_package_jobs') === 0
        && $db->count_all_results('nfse_nacional_accounting_deliveries') === 1 && $db->count_all_results('nfse_nacional_national_documents') === 3,
        'cleanup removes temporary data only');
    echo "OK: SQL link delivery, public download, replay, expiration and cleanup with preserved archive.\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($root);
}
