<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
use Multiempresa\Application\{App,AcmeCertificates,Scheduler};
use Multiempresa\Domain\Failure;
use Multiempresa\Perfex\Installer;
require_once '/app/modules/multiempresa/autoload.php';

require_once '/app/application/services/MonitorJournal.php';
use app\services\MonitorJournal;

function runCompanyMaintenanceCycle(): void
{
    $metrics = [];
    try {
        if (is_file(Installer::configPath())) {
            $app = App::environment();
            Installer::assertEnabled($app);
            try {
                $counts = $app->db->pdo->query("SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Connection_errors_max_connections')")->fetchAll(PDO::FETCH_KEY_PAIR);
                $metrics = ['connected'=>$counts['Threads_connected'] ?? null,
                    'refused'=>$counts['Connection_errors_max_connections'] ?? null,
                    'capacity'=>$app->db->pdo->query('SELECT @@max_connections')->fetchColumn()];
            } catch (PDOException) {
                // Some accounts cannot read server counters. Maintenance still runs.
            }
            (new Scheduler($app))->tick(true);
            (new AcmeCertificates($app))->tick();
            MonitorJournal::record('manutencao','ok','',0,MonitorJournal::LOG_DIR,$metrics);
        } else {
            MonitorJournal::record('manutencao','aguardando','instalacao');
        }
    } catch (Throwable $e) {
        if (!($e instanceof Failure && $e->reason === 'module_disabled')) {
            $reason = $e instanceof Failure ? $e->reason : get_class($e);
            if ($e instanceof PDOException) {
                $reason .= ' '.($e->errorInfo[1] ?? $e->getCode());
            }
            MonitorJournal::record('manutencao','falha',$e instanceof Failure ? $e->reason : 'erro',MonitorJournal::databaseCode($e),MonitorJournal::LOG_DIR,$metrics);
            error_log('Multiempresa: manutenção de domínios e fila pendente ('.$reason.').');
        } else {
            MonitorJournal::record('manutencao','desativado','module_disabled');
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
        for ($seconds = 0; $seconds < 60 && !\Multiempresa\Infrastructure\MaintenanceWakeup::consume(); $seconds++) {
            sleep(1);
        }
    }
}
