<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/autoload.php';

try {
    set_time_limit(0);
    $app = \Multiempresa\Application\App::environment();
    \Multiempresa\Perfex\Installer::assertEnabled($app);
    $imports = new \Multiempresa\Application\CompanyImport($app);
    $id = $argv[1] ?? $imports->next();
    while ($id && $imports->run($id)) {
        $id = $imports->next();
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Falha no processamento do lote de empresas: '.get_class($error).PHP_EOL);
    exit(1);
}
