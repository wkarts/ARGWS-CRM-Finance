<?php
declare(strict_types=1);
namespace NfseNacional;

/** Three-way refresh: inherited defaults follow their source; explicit edits survive. */
final class DraftDefaults
{
    public static function refresh(array $draft, array $sources): array
    {
        $previous = $draft['defaults_snapshot'] ?? [];
        foreach ($sources as $group => $next) {
            if (!is_array($next)) { continue; }
            foreach ($next as $key => $value) {
                $hasBase = array_key_exists($key, $previous[$group] ?? []);
                if (!array_key_exists($key, $draft[$group] ?? [])
                    || ($hasBase && $draft[$group][$key] === $previous[$group][$key])
                    || (!$hasBase && $group === 'provider')) {
                    $draft[$group][$key] = $value;
                }
            }
        }
        $draft['defaults_snapshot'] = $sources;
        return $draft;
    }

    /** A stale form cannot overwrite a refreshed default with its unchanged old value. */
    public static function changedInput(array $input, array $stored): array
    {
        foreach (['recipient', 'service', 'values', 'ibscbs'] as $group) {
            if (!is_array($input[$group] ?? null)) { continue; }
            foreach ($input[$group] as $key => $value) {
                if (is_scalar($value) && array_key_exists($key, $stored[$group] ?? [])
                    && (string) $value === (string) $stored[$group][$key]) { unset($input[$group][$key]); }
            }
        }
        if (is_array($input['provider_tax'] ?? null)) {
            foreach ($input['provider_tax'] as $key => $value) {
                if (is_string($value) && array_key_exists($key, $stored['provider'] ?? []) && $value === $stored['provider'][$key]) { unset($input['provider_tax'][$key]); }
            }
        }
        if (isset($input['send_provider_im']) && $input['send_provider_im'] === ($stored['provider']['send_municipal_registration'] ?? '1')) {
            unset($input['send_provider_im']);
        }
        return $input;
    }
}
