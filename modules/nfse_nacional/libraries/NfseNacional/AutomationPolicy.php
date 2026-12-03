<?php
declare(strict_types=1);
namespace NfseNacional;
final class AutomationPolicy
{
    public static function modesForTrigger($trigger): array
    {
        return match ($trigger) {
            'inherit' => ['created' => 'inherit', 'paid' => 'inherit'],
            'created' => ['created' => 'enabled', 'paid' => 'disabled'],
            'paid' => ['created' => 'disabled', 'paid' => 'enabled'],
            'disabled' => ['created' => 'disabled', 'paid' => 'disabled'],
            default => throw new \InvalidArgumentException('Selecione quando emitir a NFS-e: criação ou pagamento integral.'),
        };
    }
    /** Preserve legacy JSON on read; ambiguous old selections require an explicit review. */
    public static function triggerForModes(array $input): string
    {
        $modes = self::invoiceModes($input);
        $enabled = array_keys(array_filter($modes, static fn($mode) => $mode === 'enabled'));
        if (count($enabled) === 1) { return $enabled[0]; }
        if ($modes === self::modesForTrigger('inherit')) { return 'inherit'; }
        if ($modes === self::modesForTrigger('disabled')) { return 'disabled'; }
        return '';
    }
    public static function assertExclusive(array $input): void
    {
        if (count(array_filter(self::invoiceModes($input), static fn($mode) => $mode === 'enabled')) > 1) {
            throw new \InvalidArgumentException('Escolha apenas uma automação para esta fatura: criação ou pagamento integral.');
        }
    }
    /** Resolve the trigger before checking payment state, so an unpaid invoice cannot bypass an overlap. */
    public static function resolveTrigger(array $settings, array $input, array $inheritedEvents, string $legacyExplicit = ''): string
    {
        $modes = self::invoiceModes($input);
        $enabled = array_keys(array_filter($modes, static fn($mode) => $mode === 'enabled'));
        if (count($enabled) > 1) { return 'conflict'; }
        if (count($enabled) === 1) { return self::rule($settings, $enabled[0])['mode'] === 'disabled' ? 'disabled' : $enabled[0]; }
        if ($modes === self::modesForTrigger('inherit') && in_array($legacyExplicit, ['created', 'paid'], true)) {
            return self::rule($settings, $legacyExplicit)['mode'] === 'disabled' ? 'disabled' : $legacyExplicit;
        }
        $events = array_values(array_filter(['created', 'paid'], static fn($event) => $modes[$event] !== 'disabled'
            && self::rule($settings, $event)['mode'] !== 'disabled' && in_array($event, $inheritedEvents, true)));
        return count($events) > 1 ? 'conflict' : ($events[0] ?? 'disabled');
    }
    public static function invoiceModes(array $input = []): array
    {
        $result = ['created' => 'inherit', 'paid' => 'inherit'];
        foreach ($result as $event => $default) {
            $mode = $input[$event] ?? $default;
            if (!in_array($mode, ['inherit', 'enabled', 'disabled'], true)) { throw new \InvalidArgumentException('Regra de emissão da fatura inválida.'); }
            $result[$event] = $mode;
        }
        return $result;
    }
    public static function rule(array $settings, string $event): array
    {
        if (!in_array($event, ['paid', 'created'], true)) { throw new \InvalidArgumentException('Tipo de automação inválido.'); }
        if (isset($settings['automations'][$event])) { return $settings['automations'][$event] + ['trigger' => $event]; }
        $old = $settings['automation'] ?? [];
        return (($old['trigger'] ?? '') === $event ? $old : ['mode' => 'disabled', 'delay_minutes' => '30', 'staff_id' => '0']) + ['trigger' => $event];
    }
    public static function enabled(array $settings): bool
    {
        return self::rule($settings, 'paid')['mode'] !== 'disabled' || self::rule($settings, 'created')['mode'] !== 'disabled';
    }
    public static function sanitize(array $row): array
    {
        if (!in_array($row['mode'] ?? '', ['disabled', 'all', 'selected'], true)
            || !in_array($row['trigger'] ?? '', ['paid', 'created'], true)
            || !is_string($row['delay_minutes'] ?? null) || !preg_match('/^[0-9]{1,5}$/D', $row['delay_minutes'])
            || (int) $row['delay_minutes'] > 43200) { throw new \InvalidArgumentException('Configuração de automação inválida. Use de 0 a 43200 minutos.'); }
        return $row;
    }
    public static function eligible(array $config, object $invoice, bool $selected, string $event): bool
    {
        return ($config['mode'] ?? 'disabled') !== 'disabled'
            && ($config['trigger'] ?? '') === $event
            && (($config['mode'] ?? '') === 'all' || $selected)
            && !in_array((int) $invoice->status, [5, 6], true)
            && ($event !== 'paid' || ((int) $invoice->status === 2 && !InvoiceBilling::isFiscalOnly($invoice)));
    }
    public static function due(string $created, int $minutes): string
    {
        return (new \DateTimeImmutable($created))->modify('+' . $minutes . ' minutes')->format('Y-m-d H:i:s');
    }
}
