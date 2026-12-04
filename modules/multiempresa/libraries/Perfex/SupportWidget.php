<?php
declare(strict_types=1);

namespace Multiempresa\Perfex;

use Multiempresa\Application\GlobalSettings;

final class SupportWidget
{
    public static function render(): void
    {
        $app = $GLOBALS['pme_app'] ?? null;
        $context = $GLOBALS['pme_context'] ?? null;
        if (!$app || !$context || !$context->principal || !is_staff_logged_in()) {
            return;
        }

        try {
            $config = (new GlobalSettings($app))->interfaceSettings()['support_widget'];
            if (!$config['enabled'] || $config['base_url'] === '' || $config['token'] === '') {
                return;
            }
            $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $asset = $app->config['native_url'].'modules/multiempresa/assets/support-widget.js?v='.Version::current();
            echo '<script defer id="pme-support-widget" src="'.$escape($asset).'"'
                .' data-base-url="'.$escape($config['base_url']).'" data-token="'.$escape($config['token']).'"'
                .' data-position="'.$escape($config['position']).'" data-type="'.$escape($config['type']).'"'
                .' data-label="'.$escape($config['label']).'"></script>';
        } catch (\Throwable) {
            log_message('error', 'Multiempresa: widget de suporte indisponível.');
        }
    }
}
