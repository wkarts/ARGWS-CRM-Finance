<?php
declare(strict_types=1);
namespace NfseNacional;
final class EnvironmentDisplay
{
    public static function label(string $environment, array $settings = []): string
    {
        if ($environment === '2') { return 'Homologação — sem validade fiscal'; }
        if ($environment === '1') { return ($settings['show_production_environment'] ?? '0') === '1' ? 'Produção' : ''; }
        return 'Ambiente não identificado';
    }
}
