<?php
declare(strict_types=1);
namespace Multiempresa\Application;

use Multiempresa\Domain\Failure;

/** The transport secret has its own encrypted record and never enters the settings response. */
final class GlobalSmtp
{
    private const KEY = 'smtp_default';

    public static function defaults(): array
    {
        return ['enabled' => false, 'host' => 'mail.wwsoftwares.com.br', 'port' => 465,
            'encryption' => 'ssl', 'username' => 'suporte@wwsoftwares.com.br', 'password' => '',
            'sender' => 'suporte@wwsoftwares.com.br', 'sender_name' => 'CRM'];
    }

    public static function read(App $app): array
    {
        $row = $app->db->one('SELECT value FROM pme_settings WHERE name=?', [self::KEY]);
        return $row ? $app->vault->open($row['value']) : self::defaults();
    }

    public static function visible(array $smtp): array
    {
        $smtp['password_set'] = $smtp['password'] !== '';
        unset($smtp['password']);
        return $smtp;
    }

    public static function settings(array $input, array $saved): array
    {
        $smtp = $saved;
        foreach (['host','username','sender','sender_name','encryption','password'] as $key) {
            if (!array_key_exists($key, $input)) { continue; }
            $value = $input[$key];
            if (!is_string($value) || strlen($value) > ($key === 'password' ? 1024 : 254) || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                throw new Failure('smtp_value', 'Campo inválido na configuração de e-mail.');
            }
            if ($key !== 'password' || $value !== '') {
                $smtp[$key] = $key === 'password' ? $value : trim($value);
            }
        }
        $smtp['enabled'] = filter_var($input['enabled'] ?? $saved['enabled'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $smtp['port'] = filter_var($input['port'] ?? $saved['port'], FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1, 'max_range'=>65535]]);
        if ($smtp['enabled'] === null || $smtp['port'] === false || !in_array($smtp['encryption'], ['ssl','tls'], true)
            || !filter_var($smtp['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !filter_var($smtp['sender'], FILTER_VALIDATE_EMAIL)) {
            throw new Failure('smtp_profile', 'Confira servidor SMTP, porta, criptografia e endereço do remetente.');
        }
        if (strcasecmp($smtp['host'], $saved['host']) !== 0 && $saved['password'] !== '' && ($input['password'] ?? '') === '') {
            throw new Failure('smtp_password', 'Informe a senha para autorizar o novo servidor SMTP.');
        }
        if ($smtp['enabled'] && ($smtp['username'] === '' || $smtp['password'] === '')) {
            throw new Failure('smtp_credentials', 'Informe o usuário e a senha para ativar o SMTP global.');
        }
        return $smtp;
    }

    /** Caller holds the global settings lock and database transaction. */
    public static function store(App $app, array $smtp): void
    {
        $sealed = $app->vault->seal($smtp);
        $app->db->exec('DELETE FROM pme_settings WHERE name=?', [self::KEY]);
        $app->db->exec('INSERT INTO pme_settings(name,value) VALUES(?,?)', [self::KEY, $sealed]);
    }
}
