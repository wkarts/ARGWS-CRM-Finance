<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__).'/autoload.php';

use Multiempresa\Application\App;
use Multiempresa\Domain\{Context, Id};
use Multiempresa\Infrastructure\{Files, Schema};
use Multiempresa\Perfex\{ModuleRuntime, Runtime};

function verify(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}

$dir = sys_get_temp_dir().'/pme-gateway-'.Id::new();
$primary = $dir.'/primary';
$module = 'gerencianet_gateway';
$template = dirname(__DIR__, 2).'/'.$module;
$files = [
    'libraries/gateways/Gerencianet_gateway.php' => 'libraries/Gerencianet_gateway.php',
    'controllers/gateways/Gerencia_net.php' => 'controllers/Gerencia_net.php',
];
try {
    Files::mkdir($primary.'/application/config');
    Files::mkdir($primary.'/modules');
    symlink($template, $primary.'/modules/'.$module);
    foreach ($files as $native => $source) {
        Files::write($primary.'/application/'.$native, file_get_contents($template.'/'.$source));
    }
    $app = new App(['central'=>['dsn'=>'sqlite::memory:'], 'root'=>$primary,
        'native_prefix'=>'tbl', 'state_dir'=>$dir.'/state', 'master_key'=>base64_encode(random_bytes(32))]);
    Schema::install($app->db, 148);
    $ctx = new Context(Id::new(), Id::new(), 'database', 'tbl', 'https://example.test/acme/', 'admin', [], random_bytes(32));
    $release = ['id'=>Id::new(), 'root'=>$primary];
    $runtime = new Runtime($app);
    $hash = Files::treeHash($template);
    $app->db->exec('INSERT INTO pme_modules(company_id,name,fingerprint,active,approved_by) VALUES(?,?,?,0,?)',
        [$ctx->companyId, $module, $hash, 'test']);
    $paths = $runtime->prepare($ctx, $release);
    $base = $app->state('companies/'.$ctx->companyId.'/extensions');
    $index = [];
    foreach ($files as $native => $source) {
        verify(!file_exists($paths['application'].$native), 'Inactive gateway leaked from primary: '.$native);
        // Reproduce a previously prepared runtime and legacy installer snapshot.
        $old = file_get_contents($primary.'/application/'.$native);
        Files::write($paths['application'].$native, $old);
        Files::write($base.'/'.$module.'/'.$native, $old);
        $index[$native] = ['module'=>$module, 'hash'=>hash('sha256', $old)];
    }
    Files::write($base.'/index.json', json_encode($index, JSON_THROW_ON_ERROR));
    $runtime->prepare($ctx, $release);
    foreach ($files as $native => $source) {
        verify(!file_exists($paths['application'].$native), 'Persisted inactive gateway reappeared');
    }
    $app->db->exec('UPDATE pme_modules SET active=1 WHERE company_id=? AND name=?', [$ctx->companyId,$module]);
    $runtime->prepare($ctx, $release);
    define('FCPATH', $paths['public']);
    define('BASEPATH', $primary.'/system/');
    class App_gateway {}
    class App_Controller {}
    foreach ($files as $native => $source) {
        require $paths['application'].$native;
    }
    verify(class_exists('Gerencianet_gateway', false) && class_exists('Gerencia_net', false), 'Native entry points failed');
    $sdk = new ReflectionClass(Gerencianet\Gerencianet::class);
    verify(str_starts_with($sdk->getFileName(), realpath(FCPATH.'modules/'.$module).'/vendor/'), 'SDK loaded outside tenant');
    $app->db->exec('DELETE FROM pme_modules WHERE company_id=?', [$ctx->companyId]);
    $runtime->prepare($ctx, $release);
    foreach ($files as $native => $source) {
        verify(!file_exists($paths['application'].$native), 'An unassigned module remained in the native loader');
        verify(hash_file('sha256', $primary.'/application/'.$native)===hash_file('sha256',$template.'/'.$source), 'Changed primary gateway');
    }
    echo "OK: Efí inativo, cópias anteriores, SDK privado ativo e remoção da seleção.\n";
} finally {
    ModuleRuntime::remove($dir);
}
