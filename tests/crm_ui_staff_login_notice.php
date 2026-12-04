<?php
declare(strict_types=1);
define('BASEPATH', __DIR__);
require __DIR__ . '/../application/helpers/misc_helper.php';
require __DIR__ . '/../application/language/portuguese_br/portuguese_br_lang.php';

function _l($key) { return $GLOBALS['lang'][$key]; }
function get_option($key) { return $GLOBALS['options'][$key] ?? ''; }
function admin_url() { return 'https://crm.example.test/admin/'; }
function site_url() { return 'https://crm.example.test/'; }
function html_escape($value) { return htmlspecialchars($value, ENT_QUOTES); }
function get_instance() { return $GLOBALS['ci']; }
function total_rows($table, $where) {
    ++$GLOBALS['lookups'];
    return $GLOBALS['rows'][$table];
}
function notice() {
    ob_start();
    _maybe_mistaken_login_area_check_performed();
    return ob_get_clean();
}
function verify($ok, $scenario) {
    if (!$ok) { throw new RuntimeException($scenario); }
}

$ci = (object)['session' => new class {
    public $data = [];
    public function flashdata($key) { return $this->data[$key] ?? null; }
    public function set_flashdata($key, $value) { $this->data[$key] = $value; }
}];
$form = ['email' => 'equipe@example.test'];
$options = ['di' => time(), 'show_staff_login_area_notice' => '1'];
$rows = ['staff' => 1, 'contacts' => 0];
$lookups = 0;
verify(notice() === '', 'Abrir a tela sem uma tentativa');
_maybe_user_is_trying_to_login_into_the_clients_area_as_staff($form);
$html = notice();
verify(str_contains($html, 'Acesso da equipe') && str_contains($html, 'Acessar a área de clientes')
    && str_contains($html, admin_url()) && str_contains($html, site_url()), 'Aviso e destinos em português');
$options['show_staff_login_area_notice'] = '0';
verify(notice() === '', 'Ocultar um aviso já pendente');
$ci->session->data = [];
$lookups = 0;
_maybe_user_is_trying_to_login_into_the_clients_area_as_staff($form);
verify($lookups === 0 && notice() === '', 'Desativar também a verificação');
$options['show_staff_login_area_notice'] = '1';
$rows['contacts'] = 1;
_maybe_user_is_trying_to_login_into_the_clients_area_as_staff($form);
verify(notice() === '', 'Contato de cliente cadastrado');
$rows = ['staff' => 0, 'contacts' => 0];
_maybe_user_is_trying_to_login_into_the_clients_area_as_staff($form);
verify(notice() === '', 'E-mail sem cadastro');
$options['di'] = time() - 8 * 86400;
$rows['staff'] = 1;
_maybe_user_is_trying_to_login_into_the_clients_area_as_staff($form);
verify(notice() === '', 'Instalação fora da primeira semana');
echo "Aviso de login validado.\n";
