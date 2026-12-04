<?php
declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\Failure;

final class SupportWidgetSettings
{
    public static function defaults(): array
    {
        return ['enabled'=>false, 'base_url'=>'', 'token'=>'', 'position'=>'right', 'type'=>'standard', 'label'=>'Suporte'];
    }

    public static function validate(array $settings, array $input, string $storedToken): array
    {
        $enabled = filter_var($settings['enabled'], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($enabled === null) {
            throw new Failure('support_widget', 'A opção de ativar atendimento é inválida.');
        }
        foreach (['base_url','token','position','type','label'] as $field) {
            if (!is_string($settings[$field])) {
                throw new Failure('support_widget', 'Confira os campos do widget de suporte.');
            }
            $settings[$field] = trim($settings[$field]);
        }
        $settings['enabled'] = $enabled;
        $settings['base_url'] = rtrim($settings['base_url'], '/');
        $address = $settings['base_url'];
        if ($address !== '') {
            $parts = parse_url($address);
            $host = $parts['host'] ?? '';
            if (!filter_var($address, FILTER_VALIDATE_URL) || strtolower($parts['scheme'] ?? '') !== 'https'
                || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                || array_intersect_key($parts ?: [], array_flip(['user','pass','path','query','fragment']))) {
                throw new Failure('support_widget_url', 'Informe o endereço HTTPS do Hub, sem caminhos, parâmetros ou credenciais.');
            }
        }
        $clear = filter_var($input['clear_token'] ?? false, FILTER_VALIDATE_BOOL);
        $settings['token'] = $clear ? '' : ($settings['token'] ?: $storedToken);
        if ($settings['token'] !== '' && !preg_match('/\A[A-Za-z0-9._~-]{8,256}\z/', $settings['token'])) {
            throw new Failure('support_widget_token', 'Informe somente o token público do canal de atendimento.');
        }
        if ($enabled && ($address === '' || $settings['token'] === '')) {
            throw new Failure('support_widget_required', 'Informe o endereço do Hub e o token público para ativar o atendimento.');
        }
        if (!in_array($settings['position'], ['left','right'], true) || !in_array($settings['type'], ['standard','expanded_bubble'], true)) {
            throw new Failure('support_widget_style', 'Escolha uma posição e uma apresentação válidas.');
        }
        if (mb_strlen($settings['label']) > 50 || preg_match('/[\x00-\x1f\x7f]/', $settings['label'])) {
            throw new Failure('support_widget_label', 'Use até 50 caracteres no texto do botão.');
        }
        $settings['label'] = $settings['label'] ?: self::defaults()['label'];
        return $settings;
    }
}
