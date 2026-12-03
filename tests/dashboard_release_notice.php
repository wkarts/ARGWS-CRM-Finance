<?php
// Exercise the CRM completion hook and render the real dashboard notice.
declare(strict_types=1);
define('BASEPATH', dirname(__DIR__) . '/system/');
define('APPPATH', dirname(__DIR__) . '/application/');
define('FCPATH', dirname(__DIR__) . '/');
require APPPATH . 'config/constants.php';
require APPPATH . 'vendor/bainternet/php-hooks/php-hooks.php';
require APPPATH . 'helpers/misc_helper.php';

$hooks = new Hooks();
$version = (int) str_replace('.', '', ARGWS_VERSION);
$databaseVersion = $version;
$staffId = 1;
$admin = true;
$seen = [];
$marker = 'Oi';
$ci = (object) [
    'config' => new class { public function item($name) { return false; } },
    'app' => new class { public function get_current_db_version() { return $GLOBALS['databaseVersion']; } },
    'load' => new class {
        public function view($name, $data) {
            extract($data);
            require APPPATH . 'views/' . $name . '.php';
        }
    },
];
function hooks() { return $GLOBALS['hooks']; }
function &get_instance() { return $GLOBALS['ci']; }
function is_admin() { return $GLOBALS['admin']; }
function get_staff_user_id() { return $GLOBALS['staffId']; }
function get_option($key) { return $GLOBALS['marker']; }
function update_option($key, $value) { $GLOBALS['marker'] = $value; }
function get_staff_meta($id, $key) { return $GLOBALS['seen'][$id][$key] ?? ''; }
function update_staff_meta($id, $key, $value) { $GLOBALS['seen'][$id][$key] = $value; }
function html_escape($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
require APPPATH . 'helpers/core_hooks_helper.php';

function dashboard(): string {
    ob_start();
    _maybe_show_just_updated_message();
    return ob_get_clean();
}
function expect($ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
expect(dashboard() === '', 'Legacy greeting leaked');
hooks()->do_action('database_updated', $version, $version);
expect(dashboard() === '', 'Re-running the same version registered an update');
hooks()->do_action('database_updated', $version, 405);
$databaseVersion--;
expect(dashboard() === '', 'Notice appeared before the database matched');
$databaseVersion++;
$admin = false;
expect(dashboard() === '', 'Non-admin consumed the update');
$admin = true;
$notice = dashboard();
expect(str_contains($notice, 'CRM atualizado para a versão ' . ARGWS_VERSION), 'Missing installed release');
$publishedNotes = APPPATH . 'config/release-notes/' . ARGWS_VERSION . '.txt';
if (is_file($publishedNotes)) {
    expect(str_contains($notice, nl2br(html_escape(trim(file_get_contents($publishedNotes))))), 'Published release text missing');
}
expect(str_contains($notice, 'NFS-e Nacional e Multiempresa'), 'Skipped release notes missing');
expect(str_contains($notice, ARGWS_RELEASES_URL . '/tag/v' . ARGWS_VERSION), 'Wrong release URL');
expect(!str_contains($notice, '<script'), 'Unexpected page reload');
expect(dashboard() === '', 'Same administrator saw the notice twice');
$staffId++;
hooks()->do_action('database_updated', $version, $version);
expect(dashboard() === $notice, 'A retry or another administrator consumed the update');
$staffId++;
$marker = 'release:405:406';
expect(dashboard() === '', 'Outdated release appeared');
$marker = '<script>Oi</script>';
expect(dashboard() === '', 'Legacy HTML was displayed');
echo "Aviso de atualização do dashboard validado.\n";
