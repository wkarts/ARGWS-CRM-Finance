<?php
declare(strict_types=1);
namespace NfseNacional;

/** Resolves the initial suggestion only. Never rewrites an existing fiscal snapshot. */
final class DraftCompetence
{
    public static function today(?\DateTimeImmutable $now = null): string
    {
        $zone = new \DateTimeZone('America/Sao_Paulo');
        return ($now ?? new \DateTimeImmutable('now', $zone))->setTimezone($zone)->format('Y-m-d');
    }

    public static function valid(string $value, ?\DateTimeImmutable $now = null): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) { return false; }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('America/Sao_Paulo'));
        return $date !== false && $date->format('Y-m-d') === $value && $value <= self::today($now);
    }

    public static function resolve(array $settings, object $invoice, ?string $explicit = null, ?\DateTimeImmutable $now = null): string
    {
        if ($explicit !== null && $explicit !== '') {
            if (!self::valid($explicit, $now)) {
                throw new ValidationException(['Informe uma competência válida, não futura.']);
            }
            return $explicit;
        }
        return ($settings['draft_competence_default'] ?? '') === 'emission_date'
            ? self::today($now) : (string) ($invoice->date ?? '');
    }
}
