<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
use Multiempresa\Application\{App,AcmeCertificates,CompanyImport};
use Multiempresa\Integration\DomainReadiness;
use Multiempresa\Perfex\Installer;
require_once '/app/modules/multiempresa/autoload.php';
while (true) {
    try {
        if (is_file(Installer::configPath())) {
            $app = App::environment();
            Installer::assertEnabled($app);
            (new DomainReadiness($app))->refreshPending(2);
            (new AcmeCertificates($app))->tick();
            $queue = new CompanyImport($app);
            if ($id = $queue->next()) { $queue->launch($id); }
        }
    } catch (Throwable $e) {
        if (!($e instanceof \Multiempresa\Domain\Failure && $e->reason === 'module_disabled')) {
            error_log('Multiempresa: manutenção de domínios e fila pendente ('.get_class($e).').');
        }
    }
    sleep(60);
}
