<?php
declare(strict_types=1);
namespace NfseNacional;

/** Explicit per-company certificate use, shared by both fiscal environments. */
final class CertificateAccess
{
    public static function mode(array $settings): string
    {
        $mode = $settings['certificate_role'] ?? 'issuer';
        if (!is_string($mode) || !in_array($mode, ['issuer', 'representative'], true)) {
            throw new \InvalidArgumentException('Forma de atuação do certificado inválida.');
        }
        return $mode;
    }

    public static function load(#[\SensitiveParameter] string $bytes, #[\SensitiveParameter] string $password,
        string $issuer, array $settings): Certificate
    {
        if (self::mode($settings) === 'issuer') {
            return Certificate::fromPkcs12($bytes, $password, $issuer);
        }
        // Never changes the issuer, key material, DPS or a shared/global certificate instance.
        return Certificate::fromPkcs12($bytes, $password)->forRepresentation($issuer);
    }
}
