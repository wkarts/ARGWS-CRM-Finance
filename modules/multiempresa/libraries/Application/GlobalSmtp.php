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
        $name = $input['sender_name'] ?? $saved['sender_name'];
        if (!is_string($name) || strlen($name) > 254 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw new Failure('smtp_value', 'Nome de remetente inválido.');
        }
        $profile = SmtpSettings::validate(array_replace($saved, $input), $input, $saved['password']);
        if (strcasecmp($profile['host'], $saved['host']) !== 0 && $saved['password'] !== ''
            && $profile['password'] !== '' && ($input['password'] ?? '') === '') {
            throw new Failure('smtp_password', 'Informe a senha para autorizar o novo servidor SMTP.');
        }
        return $profile + ['sender_name'=>trim($name)];
    }

    /** Perfex 1.4.4 kept its encrypted SMTP inside the general settings record. */
    public static function importLegacy(App $app): void
    {
        $lock = new \Multiempresa\Infrastructure\AdvisoryLock($app, 'global-settings');
        $app->db->transaction(function () use ($app) {
            $row = $app->db->one('SELECT value FROM pme_settings WHERE name=?', ['global_configuration']);
            if (!$row) { return; }
            $config = $app->vault->open($row['value']);
            if (!isset($config['smtp']) || !is_array($config['smtp'])) { return; }
            if (!$app->db->one('SELECT name FROM pme_settings WHERE name=?', [self::KEY])) {
                $legacy = array_replace(SmtpSettings::defaults(), $config['smtp']);
                self::store($app, self::settings($legacy, self::defaults()));
            }
            unset($config['smtp']);
            $app->db->exec('UPDATE pme_settings SET value=? WHERE name=?',
                [$app->vault->seal($config), 'global_configuration']);
        });
    }

    /** Caller holds the global settings lock and database transaction. */
    public static function store(App $app, array $smtp): void
    {
        $sealed = $app->vault->seal($smtp);
        $app->db->exec('DELETE FROM pme_settings WHERE name=?', [self::KEY]);
        $app->db->exec('INSERT INTO pme_settings(name,value) VALUES(?,?)', [self::KEY, $sealed]);
    }
}
