<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
use Multiempresa\Application\{App,AcmeCertificates,Scheduler};
use Multiempresa\Domain\Failure;
use Multiempresa\Perfex\Installer;
require_once '/app/modules/multiempresa/autoload.php';

function runCompanyMaintenanceCycle(): void
{
    try {
        if (is_file(Installer::configPath())) {
            $app = App::environment();
            Installer::assertEnabled($app);
            (new Scheduler($app))->tick(true);
            (new AcmeCertificates($app))->tick();
        }
    } catch (Throwable $e) {
        if (!($e instanceof Failure && $e->reason === 'module_disabled')) {
            $reason = $e instanceof Failure ? $e->reason : get_class($e);
            if ($e instanceof PDOException) {
                $reason .= ' '.($e->errorInfo[1] ?? $e->getCode());
            }
            error_log('Multiempresa: manutenção de domínios e fila pendente ('.$reason.').');
        }
    } finally {
        // App and its services reference each other. Release their PDOs before the daemon sleeps.
        unset($app, $e);
        gc_collect_cycles();
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    while (true) {
        runCompanyMaintenanceCycle();
        sleep(60);
    }
}
