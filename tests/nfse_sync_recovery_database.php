<?php
declare(strict_types=1);

// Continue the disposable SQL fixture at NSU 3 with three encrypted documents.
require __DIR__ . '/../modules/nfse_nacional/tests/sync_queue_database_test.php';

use NfseNacional\{ApiException, DistributionClient, NationalService, SyncQueue};

$testTime = time() + 7200;
$clock = static function () use (&$testTime) { return $testTime; };
$beforeRecovery = $db->get('nfse_nacional_national_documents')->result_array();
$requests = [];
$note = nationalNote(4, $tax, '11144477735', '2', '2026-11-11', '2026-11-11T12:00:00-03:00');
$transport = static function ($method, $url) use (&$requests, $note) {
    $requests[] = [$method, parse_url($url, PHP_URL_PATH)];
    if (count($requests) <= 6) {
        return ['status' => 503, 'headers' => count($requests) === 6 ? ['Retry-After' => '7200'] : [], 'body' => 'Unavailable'];
    }
    if (count($requests) === 7) {
        throw new ApiException('Partial response', 200, true, [], null, 'adn_transport_partial_response');
    }
    if (count($requests) === 8) {
        throw new ApiException('Receive failure', 429, true, [], null, 'adn_transport_receive_failure', [], 8100);
    }
    return ['status' => 200, 'headers' => [], 'body' => json_encode([
        'TipoAmbiente' => 'HOMOLOGACAO', 'TipoConsulta' => 'InscricaoCertificado',
        'StatusProcessamento' => 'DOCUMENTOS_LOCALIZADOS', 'Erros' => [], 'Alertas' => [],
        'LoteDFe' => [[
            'NSU' => $note['nsu'], 'TipoDocumento' => 'NFSE', 'ChaveAcesso' => $note['access_key'],
            'ArquivoXml' => base64_encode(gzencode($note['xml'])),
        ]],
    ], JSON_THROW_ON_ERROR)];
};
$client = static fn($env, $certificate) => new DistributionClient($env, $certificate, $transport);
$worker = static fn() => new SyncQueue($model, new NationalService($model, $client, $clock), static function () {}, $clock);
$worker()->start('2', 'period', '2026-11-01', '2026-11-30');
foreach ([60, 120, 240, 480, 960, 7200, 3600, 8100] as $index => $delay) {
    $worker()->run(1);
    $run = $worker()->state('2');
    verify($run['status'] === 'waiting' && $run['recovery_kind'] === 'temporary'
        && $run['recovery_version'] === NFSE_NACIONAL_VERSION && (int) $run['failures'] === $index + 1, 'worker persists retry metadata');
    verify($run['next_run_at'] === gmdate('Y-m-d H:i:s', $testTime + $delay), 'worker persists local or longer ADN deadline');
    if ($index >= 6) {
        verify($run['recovery_code'] === ($index === 6 ? 'SYNC_TRANSPORT' : 'HTTP429'), 'preserve interrupted transport classification');
    }
    $testTime += $delay - 1;
    $worker()->start('2', 'period');
    $worker()->run(1, true);
    verify(count($requests) === $index + 1 && $repo->state('2')['last_nsu'] === '3', 'manual resume cannot shorten the wait or move NSU');
    verify($db->get('nfse_nacional_national_documents')->result_array() === $beforeRecovery, 'failed attempt preserves encrypted records');
    ++$testTime;
}
$worker()->run(1);
$run = $worker()->state('2');
verify($requests === array_fill(0, 9, ['GET', '/contribuintes/DFe/3']), 'every retry fetches the same confirmed cursor');
verify($run['date_from'] === '2026-11-01' && $run['date_to'] === '2026-11-30' && $run['mode'] === 'period', 'period survives restarts');
verify((int) $run['failures'] === 0 && $run['recovery_kind'] === '' && $repo->state('2')['last_nsu'] === '4', 'success clears failure count and advances NSU once');
verify($db->count_all_results('nfse_nacional_national_documents') === 4 && $repo->xml(4) === $note['xml'], 'one new XML after recovery');
echo "OK: MariaDB recovery after six simulated outages, truncated 200 and 429, Retry-After, manual resume, period, NSU and XML verified.\n";
