<?php
declare(strict_types=1);
define('BASEPATH', dirname(__DIR__).'/system/');
define('APPPATH', dirname(__DIR__).'/application/');
define('APP_MODULES_PATH', getenv('TEST_MODULES_PATH') ?: dirname(__DIR__).'/modules/');
require APPPATH.'libraries/App_modules.php';
require APPPATH.'services/PaymentGatewayCatalog.php';
function directory_map($path, $depth) { return array_values(array_diff(scandir($path), ['.','..'])); }
function is_admin() { return true; }
function admin_url($path) { return '/admin/'.$path; }
function html_escape($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function init_head() {}
function init_tail() {}
function form_open_multipart($url) {return '<form action="'.$url.'" enctype="multipart/form-data">';}
function form_open($url,...$args) {return '<form action="'.$url.'">';}
function form_close() {return '</form>';}
class AdminController { public $config, $session, $load, $app_modules; public function __construct() {} }
require APPPATH.'controllers/admin/Mods.php';
function expect($condition,$message) { if (!$condition) {throw new RuntimeException($message);} }
$found = array_column(App_modules::get_valid_modules(), 'name');
foreach (['asaas','nfse_nacional','multiempresa'] as $name) { expect(in_array($name,$found,true), "discovery $name"); }
expect(!in_array('issuers',$found,true),'removed module discovery');
$modules = [];
foreach ($found as $name) {
    $header = file_get_contents(APP_MODULES_PATH.$name.'/'.$name.'.php',false,null,0,8192);
    preg_match('/^Version:\s*(.+)$/mi',$header,$m);
    $modules[$name] = ['system_name'=>$name,'headers'=>['module_name'=>$name,'version'=>trim($m[1]??'')],'installed_version'=>false,'activated'=>0];
}
$mods = new Mods();
$ref = new ReflectionClass(App_modules::class);
$mods->app_modules = $ref->newInstanceWithoutConstructor();
$ref->getProperty('modules')->setValue($mods->app_modules,$modules);
$mods->config = new class {function load($name) {} function item($name){require APPPATH.'config/argws_resources.php'; return $config[$name];}};
$mods->session = new class {function userdata($key){return null;}function set_userdata($key,$value){}};
$mods->load = new class($mods->app_modules) {
    public $html, $resources;
    function __construct(public $app_modules){}
    function view($path,$data) {
        $this->resources = array_column($data['resources'],'system_name');
        extract($data);ob_start();require APPPATH.'views/'.$path.'.php';$this->html=ob_get_clean();
    }
};
putenv('CRM_HIDDEN_RESOURCES');$mods->index();
foreach (['asaas'=>'Asaas','multiempresa'=>'Multiempresa','nfse_nacional'=>'NFS-e Nacional'] as $name=>$label) {
    expect(in_array($name,$mods->load->resources,true) && str_contains($mods->load->html,$label), "catalog $name");
}
expect(str_contains($mods->load->html, $modules['asaas']['headers']['version']), 'Asaas displays the installed package version');
expect(!str_contains($mods->load->html,'Emitentes'),'removed from the rendered page');
expect(str_contains($mods->load->html,'/admin/modules/upload'),'manual upload remains available');
putenv('CRM_HIDDEN_RESOURCES=asaas');$mods->index();expect(!in_array('asaas',$mods->load->resources,true),'honor existing visibility options');
echo "OK discovery, rendered catalog, upload and installed-module visibility\n";
