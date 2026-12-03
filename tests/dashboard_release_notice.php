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
$ci->load = new class { public function view($name) {} };
function hooks() { return $GLOBALS['hooks']; }
function &get_instance() { return $GLOBALS['ci']; }
function is_admin() { return $GLOBALS['admin']; }
function get_option($key) { return $GLOBALS['marker']; }
function update_option($key, $value) { $GLOBALS['marker'] = $value; }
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
hooks()->do_action('database_updated', $version, $version);
expect(!app_dashboard_update_highlight(), 'Same-version retry rearmed highlight');
hooks()->do_action('database_updated', $version, $version - 1);
$databaseVersion--;
expect(!app_dashboard_update_highlight(), 'Incomplete update shown');
$databaseVersion++;
$admin = false;
expect(!app_dashboard_update_highlight(), 'Non-admin consumed update');
$admin = true;
expect(app_dashboard_update_highlight(), 'Confirmed update lost its green highlight');
expect(!app_dashboard_update_highlight(), 'Pending update consumed twice');
$marker = '<script>Oi</script>';
expect(!str_contains($ci->render(), $marker), 'Legacy HTML rendered');
echo "Painel validado com os cartões e a faixa verde, sem saudação.\n";
