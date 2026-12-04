<?php

declare(strict_types=1);

namespace app\services;

final class FrameEmbedding
{
    public const OPTION = 'crm_frame_ancestors';

    /** Canonical HTTPS origins, one per line in the installation's native settings. */
    public static function origins(string $value): array
    {
        if (strlen($value) > 4096) {
            throw new \InvalidArgumentException('A lista de origens ultrapassa 4096 caracteres.');
        }
        $origins = [];
        foreach (preg_split('/\r\n|\n|\r/', $value) as $line) {
            $line = trim($line, " \t");
            if ($line === '') {
                continue;
            }
            if (!preg_match('~\Ahttps://([a-z0-9.-]+)(?::([0-9]{1,5}))?/?\z~iD', $line, $parts)
                || !filter_var($parts[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                || str_ends_with($parts[1], '.')) {
                throw new \InvalidArgumentException('Informe uma origem HTTPS por linha, com domínio e porta opcional.');
            }
            $port = isset($parts[2]) ? (int)$parts[2] : 443;
            if ($port < 1 || $port > 65535) {
                throw new \InvalidArgumentException('A porta da origem deve estar entre 1 e 65535.');
            }
            $origin = 'https://'.strtolower($parts[1]).($port === 443 ? '' : ':'.$port);
            $origins[$origin] = true;
        }
        return array_keys($origins);
    }

    public static function apply(string $configured): void
    {
        try {
            $origins = self::origins($configured);
        } catch (\InvalidArgumentException $e) {
            $origins = [];
        }
        header_register_callback(static function () use ($origins) {
            // Honor explicit restrictions on sensitive endpoints, including DENY on fiscal logs.
            $ancestors = array_merge(["'self'"], $origins);
            foreach (headers_list() as $header) {
                if (stripos($header, 'X-Frame-Options:') === 0) {
                    $ancestors = strcasecmp(trim(substr($header, 16)), 'SAMEORIGIN') === 0 ? ["'self'"] : ["'none'"];
                    break;
                }
            }
            if (!$origins && !array_filter(headers_list(), static fn($h) => stripos($h, 'X-Frame-Options:') === 0)) {
                header('X-Frame-Options: SAMEORIGIN');
            }
            // Additional CSP policies intersect. Preserve script, style and other response policies.
            header('Content-Security-Policy: frame-ancestors '.implode(' ', $ancestors), false);
        });
    }
}
