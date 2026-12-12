<?php
declare(strict_types=1);
namespace NfseNacional;

/** Keep interrupted package workers observable and their AJAX response machine-readable. */
final class PackageRequestGuard
{
    public static function run(callable $work, array $csrf)
    {
        $active = true; $reserve = str_repeat(' ', 262144); $level = ob_get_level(); ob_start();
        register_shutdown_function(static function () use (&$active, &$reserve, $level, $csrf): void {
            if (!$active) { return; }
            $reserve = ''; $last = error_get_last();
            if (!$last || !in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) { return; }
            while (ob_get_level() > $level) { ob_end_clean(); }
            $message = 'O servidor interrompeu o processamento do pacote. O progresso salvo será consultado antes de continuar; os e-mails já aceitos não serão repetidos.';
            try { OperationalLog::current()->record('error', 'accounting.package', $message, [
                'http_status' => 503, 'stage' => 'background', 'operation_status' => 'failed',
                'reason' => 'PACKAGE_WORKER_INTERRUPTED', 'exception_class' => 'RuntimeException']); } catch (\Throwable $ignored) {}
            if (function_exists('log_message')) { log_message('error', 'NFS-e Nacional: PACKAGE_WORKER_INTERRUPTED. Verifique os limites do PHP/servidor.'); }
            if (!headers_sent()) { http_response_code(503); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: private, no-store'); }
            echo json_encode(['ok' => false, 'message' => $message, 'csrf' => $csrf], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        });
        try { return $work(); }
        finally { $active = false; $reserve = ''; while (ob_get_level() > $level) { ob_end_clean(); } }
    }
}
