<?php
declare(strict_types=1);

use Multiempresa\Application\App;
use Multiempresa\Perfex\Installer;

$cfg['blowfish_secret'] = file_get_contents('/var/lib/argws-crm/config/phpmyadmin.key');
$cfg['AllowArbitraryServer'] = false;
$cfg['AllowThirdPartyFraming'] = false;
$cfg['DefaultLang'] = 'pt_BR';
$cfg['TempDir'] = sys_get_temp_dir() . '/argws-phpmyadmin';
$cfg['ServerDefault'] = 1;

// Caddy revalidates the CRM session and the database grant on every request.
if (!defined('BASEPATH')) {
    define('BASEPATH', '/app/system/');
}
require_once '/app/application/config/app-config.php';
$host = APP_DB_HOSTNAME;
$port = 3306;
if (preg_match('/^([^:]+):([0-9]+)$/D', $host, $parts)) {
    [, $host, $port] = $parts;
}
$server = static function (array $connection, string $label): array {
    $settings = [
        'host' => $connection['host'], 'port' => (string) ($connection['port'] ?? 3306),
        'verbose' => $label, 'auth_type' => 'config', 'AllowNoPassword' => false,
        'user' => $connection['username'], 'password' => $connection['password'],
        'only_db' => [addcslashes($connection['database'], '_%\\')],
    ];
    if (!empty($connection['socket'])) {
        $settings['socket'] = $connection['socket'];
    }
    if (!empty($connection['ssl_ca'])) {
        $settings['ssl'] = true;
        $settings['ssl_ca'] = $connection['ssl_ca'];
        $settings['ssl_verify'] = true;
    }
    return $settings;
};
$primary = $server([
    'host' => $host, 'port' => $port, 'database' => APP_DB_NAME,
    'username' => APP_DB_USERNAME, 'password' => APP_DB_PASSWORD,
], 'Empresa principal');
if (defined('APP_DB_ENCRYPT') && APP_DB_ENCRYPT) {
    $primary['ssl'] = true;
    if (is_array(APP_DB_ENCRYPT)) {
        $primary += array_intersect_key(APP_DB_ENCRYPT, array_flip(['ssl_ca', 'ssl_cert', 'ssl_key', 'ssl_verify']));
    }
}
$cfg['Servers'][1] = $primary;
$endpoints = [strtolower($host) . ':' . $port => true];
require_once '/app/modules/multiempresa/autoload.php';
if (is_file(Installer::configPath())) {
    try {
        $app = App::environment();
        $companies = $app->db->all("SELECT id, name, secrets FROM pme_companies
            WHERE status <> 'removed' AND schema_version > 0 ORDER BY name, id");
        foreach ($companies as $company) {
            try {
                $connection = $app->vault->open($company['secrets'])['connection'] ?? [];
                if (empty($connection['host']) || empty($connection['database'])
                    || empty($connection['username']) || ($connection['password'] ?? '') === '') {
                    continue;
                }
                // Stable identifiers keep an open tab tied to its original company.
                $id = 65536 + (int) hexdec(substr(hash('sha256', $company['id']), 0, 12));
                $cfg['Servers'][$id] = $server($connection, $company['name'] . ' — ' . $connection['database']);
                $endpoints[strtolower($connection['host']) . ':' . ($connection['port'] ?? 3306)] = true;
            } catch (Throwable $error) {
                error_log('phpMyAdmin: credencial de empresa indisponível no Multiempresa.');
            }
        }
    } catch (Throwable $error) {
        error_log('phpMyAdmin: catálogo Multiempresa indisponível.');
    }
}

// An explicitly configured independent server still uses its own credentials.
foreach (explode(',', getenv('CRM_DATABASE_ADMIN_HOSTS') ?: '') as $offset => $entry) {
    if (!preg_match('/^([a-zA-Z0-9_.-]+|\[[0-9a-fA-F:]+\])(?::([0-9]{1,5}))?$/D', trim($entry), $parts)) {
        continue;
    }
    $host = trim($parts[1], '[]');
    $port = (int) ($parts[2] ?? 3306);
    $endpoint = strtolower($host) . ':' . $port;
    if (isset($endpoints[$endpoint]) || $port < 1 || $port > 65535 || $offset >= 65534) {
        continue;
    }
    $endpoints[$endpoint] = true;
    $cfg['Servers'][$offset + 2] = [
        'host' => $host, 'port' => (string) $port, 'verbose' => trim($entry),
        'auth_type' => 'cookie', 'AllowNoPassword' => false,
    ];
}

// A bookmark to a removed company must never execute a request on the primary database.
$requestedServer = $_REQUEST['server'] ?? null;
if ($requestedServer !== null && (!is_scalar($requestedServer) || !isset($cfg['Servers'][(string) $requestedServer]))) {
    $cfg['ServerDefault'] = 0;
}
