<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/autoload.php';

try {
    set_time_limit(0);
    $app = \Multiempresa\Application\App::environment();
    \Multiempresa\Perfex\Installer::assertEnabled($app);
    (new \Multiempresa\Application\RestoreJobs($app))->run($argv[1] ?? '');
} catch (Throwable $e) {
    fwrite(STDERR, 'Falha na rotina de restauração: '.get_class($e).PHP_EOL);
    exit(1);
}
