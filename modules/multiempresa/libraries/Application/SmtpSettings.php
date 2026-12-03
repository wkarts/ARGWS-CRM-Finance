<?php
declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\Failure;

final class SmtpSettings
{
    public static function defaults(): array
    {
        return ['enabled'=>false, 'host'=>'', 'port'=>587, 'encryption'=>'tls', 'sender'=>'', 'username'=>'', 'password'=>''];
    }

    public static function validate(array $settings, array $input, string $savedPassword): array
    {
        $enabled = filter_var($settings['enabled'], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        $port = filter_var($settings['port'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>65535]]);
        $encryption = $settings['encryption'];
        if ($enabled === null || $port === false || !in_array($encryption, ['tls', 'ssl', 'none'], true)) {
            throw new Failure('smtp_settings', 'Confira a opção de uso, a porta e a segurança da conexão SMTP.');
        }
        foreach (['host', 'sender', 'username', 'password'] as $field) {
            if (!is_string($settings[$field]) || strlen($settings[$field]) > 4096 || preg_match('/[\x00-\x1f\x7f]/', $settings[$field])) {
                throw new Failure('smtp_settings', 'Os dados do SMTP contêm um campo inválido.');
            }
        }
        $host = trim($settings['host']);
        $address = str_starts_with($host, '[') && str_ends_with($host, ']') ? substr($host, 1, -1) : $host;
        if ($host !== '' && !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) && !filter_var($address, FILTER_VALIDATE_IP)) {
            throw new Failure('smtp_host', 'Informe o nome ou IP do servidor SMTP, sem protocolo, porta ou caminho.');
        }
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $host = '['.$address.']';
        } elseif ($address !== $host) {
            $host = $address;
        }
        $sender = trim($settings['sender']);
        if ($sender !== '' && !filter_var($sender, FILTER_VALIDATE_EMAIL)) {
            throw new Failure('smtp_sender', 'Informe um endereço de remetente válido.');
        }
        $username = trim($settings['username']);
        $clear = filter_var($input['clear_password'] ?? false, FILTER_VALIDATE_BOOL);
        $password = $clear ? '' : ($settings['password'] === '' ? $savedPassword : $settings['password']);
        if ($enabled && ($host === '' || $sender === '')) {
            throw new Failure('smtp_required', 'Informe o servidor e o remetente para ativar o SMTP global.');
        }
        if ($enabled && ($username !== '' && $password === '' || $password !== '' && $encryption === 'none')) {
            throw new Failure('smtp_authentication', 'Para autenticar no SMTP, informe a senha e selecione TLS ou SSL.');
        }
        return [
            'enabled'=>$enabled, 'host'=>$host, 'port'=>$port, 'encryption'=>$encryption,
            'sender'=>$sender, 'username'=>$username, 'password'=>$password,
        ];
    }
}
