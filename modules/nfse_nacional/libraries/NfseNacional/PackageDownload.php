<?php
declare(strict_types=1);
namespace NfseNacional;

/** Shared streaming response for staff and recipient downloads. No entire ZIP in PHP's output buffer. */
final class PackageDownload
{
    public static function range(?string $range, int $size): array
    {
        if ($size < 1) { throw new \RuntimeException('Arquivo vazio.'); }
        if ($range === null || $range === '') { return [0, $size - 1, false]; }
        if (!preg_match('/^bytes=([0-9]{0,15})-([0-9]{0,15})$/D', $range, $m) || ($m[1] === '' && $m[2] === '')) { throw new \RuntimeException('Intervalo de download inválido.', 416); }
        if ($m[1] === '') { $count = (int) $m[2]; if ($count < 1) { throw new \RuntimeException('Intervalo de download inválido.', 416); } $start = max(0, $size - $count); $end = $size - 1; }
        else { $start = (int) $m[1]; $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1); }
        if ($start >= $size || $end < $start) { throw new \RuntimeException('Intervalo de download inválido.', 416); }
        return [$start, $end, true];
    }
    public static function selected(iterable $chunks, int $start, int $end): \Generator
    {
        $offset = 0;
        foreach ($chunks as $chunk) {
            $next = $offset + strlen($chunk);
            if ($next > $start && $offset <= $end) { yield substr($chunk, max(0, $start - $offset), min($next - 1, $end) - max($offset, $start) + 1); }
            $offset = $next;
            if ($offset > $end) { break; }
        }
    }
    public static function send(array $payload): void
    {
        $size = (int) ($payload['size'] ?? strlen($payload['bytes'] ?? '')); $name = $payload['filename'];
        if (!preg_match('/^[A-Za-z0-9._-]{1,190}\.zip$/D', $name)) { throw new \RuntimeException('Nome do arquivo inválido.'); }
        [$start, $end, $partial] = self::range($_SERVER['HTTP_RANGE'] ?? null, $size);
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        while (ob_get_level() > 0) { ob_end_clean(); }
        @ini_set('zlib.output_compression', '0');
        http_response_code($partial ? 206 : 200);
        header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . ($end - $start + 1)); header('Accept-Ranges: bytes');
        if ($partial) { header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size); }
        header('Cache-Control: private, no-store, max-age=0'); header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex, nofollow, noarchive'); header('X-Accel-Buffering: no');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            $chunks = $payload['chunks'] ?? [$payload['bytes']];
            foreach (self::selected($chunks, $start, $end) as $chunk) { echo $chunk; flush(); if (connection_aborted()) { break; } }
        }
    }
}
