<?php
declare(strict_types=1);
namespace NfseNacional;

/** GET-only recovery policy. It never edits fiscal documents or chooses a new NSU. */
final class SyncRecovery
{
    public static function version(): string
    { return defined('NFSE_NACIONAL_VERSION') ? (string) NFSE_NACIONAL_VERSION : '1.4.8'; }

    public static function classify(\Throwable $error, int $failures): array
    {
        $kind = 'internal'; $code = 'SYNC_INTERNAL'; $retry = false; $minimum = 0;
        if ($error instanceof SyncFailure) {
            $code = $error->diagnostics()['reason'] ?? 'SYNC_INTERNAL';
            if (in_array($error->stage, ['batch_validation', 'document_validation'], true)) { $kind = 'document'; }
            elseif ($error->stage === 'certificate') { $kind = 'credentials'; }
            elseif ($error->stage === 'persistence') { $kind = 'storage'; $retry = $failures <= 3; }
            elseif ($error->stage === 'request') { $kind = 'response'; $retry = $failures <= 3; }
        } elseif ($error instanceof ApiException) {
            $status = $error->httpStatus(); $category = $error->diagnosticCategory();
            $codes = array_values(array_unique(array_filter(array_column($error->errors(), 'code'), 'is_string')));
            $code = $codes[0] ?? ($status ? 'HTTP' . $status : 'SYNC_TRANSPORT');
            $minimum = $error->retryAfter();
            if (in_array($status, [401,403], true) || array_intersect($codes, ['E2210','E2211','E2212','E2213','E2241','E2243','E2245'])
                || in_array($category, ['adn_transport_certificate','adn_transport_tls_verification'], true)) {
                $kind = 'credentials';
            } elseif ($category === 'adn_configuration' || $category === 'adn_transport_response_limit'
                || array_intersect($codes, ['E2244','E2246','E2247'])) { $kind = 'configuration'; }
            elseif (in_array($category, ['adn_document_validation','adn_batch_validation'], true)
                || array_filter($codes, static fn($c) => str_starts_with($c, 'SYNC_'))) { $kind = 'document'; }
            elseif ($status >= 200 && $status < 300 && in_array($category, ['adn_transport_dns', 'adn_transport_connect',
                'adn_transport_timeout', 'adn_transport_empty_reply', 'adn_transport_send_failure', 'adn_transport_receive_failure',
                'adn_transport_partial_response', 'adn_transport_http2'], true)) { $kind = 'temporary'; $code = 'SYNC_TRANSPORT'; $retry = true; }
            elseif ($status === 0 || in_array($status, [408,425,429,500,502,503,504], true)
                || ($codes && !array_diff($codes, ['E999','E2214']))) { $kind = 'temporary'; $retry = true; }
            elseif ($status >= 200 && $status < 300 && in_array($category, ['adn_http_response','adn_json_decode'], true)) {
                $kind = 'response'; $retry = $failures <= 3;
            } else { $kind = 'document'; }
        } elseif ($error->getCode() === 403) { $kind = 'credentials'; $code = 'SYNC_PERMISSION'; }
        $delay = $retry ? max($minimum, min(3600, 60 * (2 ** min(6, max(0, $failures - 1))))) : 0;
        return ['kind'=>$kind, 'code'=>preg_match('/^[A-Z0-9_]{1,64}$/D', $code) ? $code : 'SYNC_UNKNOWN', 'retry'=>$retry, 'delay'=>$delay];
    }

    /** One revalidation after a code update, only for resumable failed executions. */
    public static function recheckAfterUpdate(array $run): bool
    {
        return ($run['status'] ?? '') === 'failed' && (int) ($run['failures'] ?? 0) > 0
            && ($run['recovery_version'] ?? '') !== self::version()
            && in_array($run['recovery_kind'] ?? '', ['', 'document', 'temporary', 'response'], true);
    }

    public static function message(array $decision, string $detail): string
    {
        if ($decision['retry']) {
            return ($decision['kind'] === 'temporary' ? 'Falha temporária. A sincronização será retomada automaticamente no horário indicado.'
                : 'A consulta ou gravação não foi concluída. Uma nova tentativa automática foi agendada.')
                . ' Código: ' . $decision['code'] . '. Notas e NSU confirmado preservados.';
        }
        $help = match ($decision['kind']) {
            'credentials' => 'Confira o certificado e as permissões e use Retomar sincronização.',
            'configuration' => 'Confira a configuração da consulta e use Retomar sincronização.',
            'storage' => 'Confira o armazenamento e os logs antes de retomar.',
            default => 'Confira o diagnóstico antes de retomar. Nenhum documento foi pulado.',
        };
        return 'Sincronização pausada para revisão. ' . $help . ' Código: ' . $decision['code'] . '. ' . $detail;
    }
}
