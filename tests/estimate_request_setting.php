<?php
declare(strict_types=1);
define('BASEPATH', dirname(__DIR__) . '/system/');
define('APPPATH', dirname(__DIR__) . '/application/');
require APPPATH . 'helpers/estimates_helper.php';
class Unavailable extends RuntimeException {}
class NativeFormAccess extends RuntimeException {}
class ClientsController {
    public $load;
    public function __construct() {
        $this->load = new class {
            public function model($name) { throw new NativeFormAccess($name); }
        };
    }
}
class AdminController extends ClientsController {}
function show_404() { throw new Unavailable(); }
function get_option($key) { return $GLOBALS['setting']; }
require APPPATH . 'controllers/Forms.php';
require APPPATH . 'controllers/admin/Estimate_request.php';
foreach ([null, '', '0', '1', '0'] as $setting) {
    $enabled = $setting !== '0';
    foreach ([fn() => new Estimate_request(), fn() => (new Forms())->quote('saved-key')] as $open) {
        try {
            $open();
            throw new RuntimeException('Unexpected controller response');
        } catch (Unavailable $e) {
            if ($enabled) { throw new RuntimeException('Reactivation failed'); }
        } catch (NativeFormAccess $e) {
            if (!$enabled || $e->getMessage() !== 'estimate_request_model') {
                throw new RuntimeException('Access to disabled form');
            }
        }
    }
}
echo "Pedidos de orçamento: desativação e reativação validadas para acesso público e administrativo.\n";
