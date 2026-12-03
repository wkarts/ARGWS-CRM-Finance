<?php

declare(strict_types=1);

/** Presentation and lookup policy only. Never rewrites identifiers or stored content. */
final class EmailTemplateLocale
{
    private static ?array $labels = null;

    private static function labels(): array
    {
        if (self::$labels === null) {
            self::$labels = json_decode((string) file_get_contents(__DIR__.'/email_templates_ptbr/interface.json'), true, 512, JSON_THROW_ON_ERROR);
        }
        return self::$labels;
    }

    public static function languageLabel(string $language): string
    {
        return self::labels()['languages'][$language] ?? ucwords(str_replace(['-', '_'], ' ', $language));
    }

    public static function groupLabel(string $group): string
    {
        return self::labels()['groups'][$group] ?? ucwords(str_replace(['-', '_'], ' ', $group));
    }

    public static function fieldLabel(array $field): string
    {
        $name = (string) ($field['name'] ?? '');
        $key = (string) ($field['key'] ?? '');
        // Exact factory key/name pair only: custom labels and fields remain intact.
        return self::labels()['fields'][$key][$name] ?? $name;
    }
}
