<?php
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
$admin = true;
$marker = '';
$staffId = 1;
$seen = [];
$ci = new class {
    public $config;
    public $app;
    public $load;
    public function render(): string {
        ob_start();
        $google_ids_calendars = [];
        require APPPATH . 'views/admin/dashboard/dashboard.php';
        return ob_get_clean();
    }
};
$ci->config = new class { public function item($name) { return false; } };
$ci->app = new class { public function get_current_db_version() { return $GLOBALS['databaseVersion']; } };
$ci->load = new class { public function view($name, $data = []) {
    if ($name === 'admin/dashboard/release_notice') {
        extract($data, EXTR_SKIP);
        require APPPATH . 'views/' . $name . '.php';
    }
} };
function hooks() { return $GLOBALS['hooks']; }
function &get_instance() { return $GLOBALS['ci']; }
function is_admin() { return $GLOBALS['admin']; }
function get_option($key) { return $GLOBALS['marker']; }
function update_option($key, $value) { $GLOBALS['marker'] = $value; }
function get_staff_user_id() { return $GLOBALS['staffId']; }
function get_staff_meta($id, $key) { return $GLOBALS['seen'][$id][$key] ?? ''; }
function update_staff_meta($id, $key, $value) { $GLOBALS['seen'][$id][$key] = $value; }
function html_escape($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function init_head() {}
function init_tail() {}
function _l($key) { return $key; }
function render_dashboard_widgets($position) { echo '<article>' . $position . '</article>'; }
require APPPATH . 'helpers/core_hooks_helper.php';
function expect($ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
foreach (['OI', '<div class="col-md-12"><div class="alert alert-success bold"><h4 class="bold">Ol'] as $legacy) {
    $marker = $legacy;
    $html = $ci->render();
    expect(!preg_match('/>\s*O[il]\s*</i', $html), 'Greeting still visible');
    expect(str_contains($html, 'alert alert-success bold clearfix'), 'Native green highlight missing');
    expect(str_contains($html, '<article>top-12</article>'), 'Dashboard cards missing');
}
$title = 'CRM atualizado para a versão ' . ARGWS_VERSION;
hooks()->do_action('database_updated', $version, $version);
expect(!str_contains($ci->render(), $title), 'Same-version retry rearmed notice');
hooks()->do_action('database_updated', $version, $version - 1);
$databaseVersion--;
expect(!str_contains($ci->render(), $title), 'Incomplete update shown');
$databaseVersion++;
$admin = false;
expect(!str_contains($ci->render(), $title), 'Non-admin saw update');
$admin = true;
$html = $ci->render();
$notes = trim(file_get_contents(APPPATH . 'config/release-notes/' . ARGWS_VERSION . '.txt'));
expect(str_contains($html, $title), 'Missing confirmed release');
expect($notes !== '' && str_contains($html, nl2br(html_escape($notes))), 'Missing published release notes');
expect(str_contains($html, ARGWS_RELEASES_URL . '/tag/v' . ARGWS_VERSION), 'Missing release link');
expect(str_contains($html, 'alert alert-success bold clearfix') && substr_count($html, '<article>') === 8, 'Dashboard highlight or widgets missing');
expect(!preg_match('/>\s*O[il]!?\s*</i', $html), 'Truncated greeting visible');
expect(!str_contains($ci->render(), $title), 'Same administrator saw the update twice');
$staffId++;
hooks()->do_action('database_updated', $version, $version);
expect(str_contains($ci->render(), $title), 'First administrator or a retry consumed the notice for the second');
$staffId++;
$marker = 'release:405:407';
expect(!str_contains($ci->render(), $title), 'Stale update shown');
$marker = '<script>Oi</script>';
expect(!str_contains($ci->render(), $marker), 'Legacy HTML rendered');
echo "Aviso e notas por administrador, cartões e faixa verde validados.\n";
