<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/autoload.php';

try {
    set_time_limit(0);
    $app = \Multiempresa\Application\App::environment();
    \Multiempresa\Perfex\Installer::assertEnabled($app);
    $bulk = new \Multiempresa\Application\CompanyBulk($app);
    $id = $argv[1] ?? $bulk->next();
    while ($id && $bulk->run($id)) {
        $id = $bulk->next();
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Falha no processamento do lote administrativo: '.get_class($error).PHP_EOL);
    exit(1);
}
