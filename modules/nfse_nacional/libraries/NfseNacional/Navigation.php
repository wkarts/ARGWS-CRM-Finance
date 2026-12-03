<?php
declare(strict_types=1);
namespace NfseNacional;

final class Navigation
{
    /** Only consultation pages in the same company/admin origin may be return targets. */
    public static function safeReturn(mixed $value, string $adminBase): ?string
    {
        if (!is_string($value) || strlen($value) > 4096 || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) { return null; }
        $url = parse_url($value); $base = parse_url(rtrim($adminBase, '/') . '/');
        if (!$url || !$base || isset($url['user']) || isset($url['pass'])
            || ($url['scheme'] ?? '') !== ($base['scheme'] ?? '') || ($url['host'] ?? '') !== ($base['host'] ?? '')
            || ($url['port'] ?? null) !== ($base['port'] ?? null)) { return null; }
        $path = $url['path'] ?? ''; $prefix = $base['path'] ?? '/admin/';
        if (!str_starts_with($path, $prefix) || preg_match('~(?:%2e|%2f|%5c|/\.{1,2}(?:/|$))~i', $path)) { return null; }
        $route = substr($path, strlen($prefix));
        if (!preg_match('~^(?:invoices(?:/(?:recurring|list_invoices/[1-9][0-9]*|invoice(?:/[1-9][0-9]*)?))?|clients(?:/client/[1-9][0-9]*)?|nfse_nacional(?:/(?:document/[1-9][0-9]*|reports|national(?:/(?:issued|received))?|accounting|logs|log_detail|competence_rates|automation))?|settings)/?$~D', $route)) { return null; }
        return $value;
    }

    public static function destination(array $candidates, string $adminBase, int $invoiceId, ?string $current = null): array
    {
        foreach ($candidates as $candidate) {
            $url = self::safeReturn($candidate, $adminBase);
            if (!$url || ($current && parse_url($url, PHP_URL_PATH) === parse_url($current, PHP_URL_PATH))) { continue; }
            $route = substr((string) parse_url($url, PHP_URL_PATH), strlen(rtrim((string) parse_url($adminBase, PHP_URL_PATH), '/') . '/'));
            $label = str_starts_with($route, 'invoices') ? 'Voltar às faturas' : (str_starts_with($route, 'clients') ? 'Voltar ao cliente' : 'Voltar');
            return ['url' => $url, 'label' => $label];
        }
        return ['url' => rtrim($adminBase, '/') . '/invoices' . ($invoiceId > 0 ? '#' . $invoiceId : ''), 'label' => 'Voltar às faturas'];
    }
}
