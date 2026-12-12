<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit; }
use Multiempresa\Application\App;
use Multiempresa\Domain\Context;
use NfseNacional\{Crypto, PackageFiles};

$root = sys_get_temp_dir() . '/nfse-company-' . bin2hex(random_bytes(8));
$company = str_repeat('a', 32);
$other = str_repeat('b', 32);
define('BASEPATH', __DIR__);
define('PME_CONTEXT_READY', true);
define('FCPATH', $root . '/companies/' . $company . '/releases/test/public/');
require __DIR__ . '/../modules/multiempresa/autoload.php';
require __DIR__ . '/../modules/nfse_nacional/autoload.php';
require __DIR__ . '/../modules/nfse_nacional/helpers/nfse_nacional_helper.php';

function db_prefix() { return 'tenant_'; }
function &get_instance() { return $GLOBALS['ci']; }
function checkCompanyPackage($ok, $message) { if (!$ok) { throw new RuntimeException($message); } }

$ci = (object) ['db' => (object) ['database' => 'fixture', 'hostname' => 'localhost']];
$GLOBALS['pme_app'] = $app = new App([
    'central' => ['dsn' => 'sqlite::memory:', 'table_prefix' => 'core_multiempresa_'],
    'master_key' => base64_encode(random_bytes(32)), 'state_dir' => $root,
]);
$GLOBALS['pme_context'] = new Context($company, str_repeat('c', 32), 'database', db_prefix(),
    'https://crm.example.invalid/company/', '', [], random_bytes(32));
$model = new class {
    public function crypto() { return new Crypto($GLOBALS['pme_context']->encryptionKey, nfse_nacional_scope()); }
};
$job = bin2hex(random_bytes(16));
$uploads = $app->state('companies/' . $company . '/uploads');
$foreign = $app->state('companies/' . $other . '/uploads');
$alias = FCPATH . 'uploads';
try {
    mkdir(FCPATH, 0700, true);
    mkdir($uploads, 0700, true);
    mkdir($foreign, 0700, true);
    symlink($uploads, $alias);
    $files = new PackageFiles($model, $job);
    $files->put('part-1', 'fixture');
    $folder = $uploads . '/nfse_nacional/packages/' . nfse_nacional_scope() . '/' . $job;
    checkCompanyPackage(is_file($folder . '/part-1.meta') && (new PackageFiles($model, $job))->get('part-1') === 'fixture',
        'company runtime must use its own persistent uploads');
    unlink($alias);
    symlink($foreign, $alias);
    $rejected = false;
    try { (new PackageFiles($model, $job))->put('part-1', 'foreign'); } catch (RuntimeException $e) { $rejected = true; }
    checkCompanyPackage($rejected && !file_exists($foreign . '/nfse_nacional'), 'foreign company upload root rejected');
    unlink($alias);
    symlink($uploads, $alias);
    $files->remove();
    symlink($foreign, $folder);
    $rejected = false;
    try { (new PackageFiles($model, $job))->put('part-1', 'foreign'); } catch (RuntimeException $e) { $rejected = true; }
    checkCompanyPackage($rejected && !file_exists($foreign . '/part-1.meta'), 'nested alias rejected');
    echo "OK: storage linked by Multiempresa, isolation and nested alias rejection.\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        $file->isLink() || !$file->isDir() ? unlink($file->getPathname()) : rmdir($file->getPathname());
    }
    rmdir($root);
}
