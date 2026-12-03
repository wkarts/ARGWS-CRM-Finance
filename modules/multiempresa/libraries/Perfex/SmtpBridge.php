<?php
declare(strict_types=1);

namespace Multiempresa\Perfex;

use Multiempresa\Application\GlobalSmtp;
use Multiempresa\Domain\Failure;

final class SmtpBridge
{
    private static bool $registered = false;
    private static array $options = [];
    private static string $senderName = '';

    public static function register(): void
    {
        if (self::$registered) { return; }
        self::$registered = true;
        $ci = get_instance();
        // The native settings editor must read and save the company's own values.
        if (isset($ci->router)) {
            $controller = strtolower((string)$ci->router->fetch_class());
            $method = strtolower((string)$ci->router->fetch_method());
            if ($controller === 'settings' || ($controller === 'emails'
                && in_array($method, ['sent_smtp_test_email','send_smtp_test_email'], true))) { return; }
        }
        $protocol = strtolower(trim((string)get_option('email_protocol')));
        if (!in_array($protocol, ['', 'smtp'], true) || trim((string)get_option('smtp_host')) !== '') { return; }

        try {
            $app = $GLOBALS['pme_app'] ?? multiempresa_app();
            $smtp = GlobalSmtp::read($app);
        } catch (Failure | \PDOException | \JsonException $error) {
            log_message('error', 'Multiempresa: não foi possível carregar o SMTP global.');
            return;
        }
        if (!$smtp['enabled']) { return; }

        // Load native configuration first, including installation-specific my_email.php.
        $ci->load->library('email');
        $mailer = $ci->email;
        $nativeProtocol = strtolower((string)($mailer->protocol ?? ''));
        // App_mailer normalizes a missing protocol to "mail", even on an untouched installation.
        $implicitMail = $nativeProtocol === 'mail' && $protocol === ''
            && !(defined('APPPATH') && is_file(APPPATH.'config/my_email.php'));
        if (trim((string)($mailer->smtp_host ?? '')) !== ''
            || (!$implicitMail && !in_array($nativeProtocol, ['', 'smtp'], true))) { return; }

        $auth = $smtp['password'] !== '';
        $username = $auth ? ($smtp['username'] !== '' ? $smtp['username'] : $smtp['sender']) : '';
        $encryption = $smtp['encryption'] === 'none' ? '' : $smtp['encryption'];
        $mailer->initialize([
            'protocol' => 'smtp',
            'smtp_host' => $smtp['host'],
            'smtp_port' => $smtp['port'],
            'smtp_crypto' => $encryption,
            'smtp_auth' => $auth,
            'smtp_user' => $username,
            'smtp_pass' => $smtp['password'],
            'smtp_conn_options' => [],
        ]);
        // Legacy modules check for a saved password before using the native mailer.
        // Its actual credential is used only by that transport.
        self::$options = [
            'smtp_host' => $smtp['host'], 'smtp_port' => (string)$smtp['port'],
            'smtp_encryption' => $encryption, 'smtp_username' => $username,
            'smtp_email' => $smtp['sender'], 'smtp_password' => $auth ? 'multiempresa:managed' : '',
            'email_protocol' => 'smtp',
        ];
        self::$senderName = $smtp['sender_name'];
        hooks()->add_filter('get_option', [self::class, 'option'], 99, 2);
        hooks()->add_filter('email_template_from_headers', [self::class, 'headers']);
        hooks()->add_filter('before_send_simple_email', [self::class, 'simple']);
    }

    public static function option($value, $name)
    {
        return self::$options[$name] ?? $value;
    }

    public static function headers(array $headers): array
    {
        $headers['fromemail'] = self::$options['smtp_email'];
        $headers['fromname'] = self::$senderName;
        return $headers;
    }

    public static function simple(array $message): array
    {
        $message['from_email'] = self::$options['smtp_email'];
        $message['from_name'] = self::$senderName;
        return $message;
    }
}
