<?php
// Synthetic, local-only HTTP adapter. Never load real Perfex credentials or send mail.
if (!in_array(PHP_SAPI, ['cli','cli-server'], true) || !getenv('NFSE_PUBLIC_FIXTURE')) { http_response_code(404); exit; }
define('BASEPATH', __DIR__);
$fixture147 = json_decode(file_get_contents(getenv('NFSE_PUBLIC_FIXTURE')), true, 32, JSON_THROW_ON_ERROR);
define('FCPATH', $fixture147['root'] . '/');
require dirname(__DIR__,2) . '/autoload.php';
function site_url($route) { return 'https://' . ($_SERVER['HTTP_HOST'] ?? 'crm.example.invalid') . ($GLOBALS['fixture147']['route_base'] ?? '/') . $route; }
function db_prefix() { return $GLOBALS['fixture147']['prefix']; }
function &get_instance() { return $GLOBALS['publicCi147']; }
function show_error($message,$status=500) { http_response_code($status); echo htmlspecialchars($message,ENT_QUOTES,'UTF-8'); }
final class PublicDb147 {
 public bool $save_queries=false,$db_debug=false;
 public string $database='public_fixture147',$hostname='localhost';private array $where=[];
 function limit($n){return $this;}
 function where($field,$value){$this->where[$field]=$value;return $this;}function order_by(...$args){return $this;}
 function get($table){$rows=$GLOBALS['fixture147']['tables'][$table]??[];$conditions=$this->where;$this->where=[];$rows=array_values(array_filter($rows,static function($r)use($conditions){foreach($conditions as $k=>$v){if(($r[$k]??null)!==$v){return false;}}return true;}));return new class($rows){function __construct(private array $rows){}function row_array(){return $this->rows[0]??[];}function result_array(){return $this->rows;}};}
}
final class PublicModel147 {
 public $db;function __construct(){$this->db=$GLOBALS['publicCi147']->db;}function settings(){return ['provider'=>['tax_id'=>$GLOBALS['fixture147']['issuer']??'11222333000181','name'=>$GLOBALS['fixture147']['company_name']??'Empresa HTTP de teste']];}
 function lock($key, $callback){return $callback();}
 function crypto(){return new \NfseNacional\Crypto('only-synthetic-http-fixture-key-147',nfse_nacional_scope());}
}
final class PublicOutput147 {public string $body='';function set_content_type($type){header('Content-Type: '.$type);return $this;}function set_output($body){$this->body=$body;return $this;}function enable_profiler($v){}function set_header($v){header($v);return $this;}}
final class PublicInput147 {function method(){return strtolower($_SERVER['REQUEST_METHOD']??'GET');}function get($k){return $_GET[$k]??null;}}
final class PublicLoad147 {
 function __construct(private $controller){}function model($name){if($name!=='nfse_nacional/nfse_nacional_model'){throw new RuntimeException('Unexpected model');}$this->controller->nfse_nacional_model=new PublicModel147();}
 function view($name,$data){extract($data);require dirname(__DIR__,2).'/views/package_download.php';}
}
class App_Controller {public $load,$output,$input,$nfse_nacional_model;function __construct(){$this->load=new PublicLoad147($this);$this->output=new PublicOutput147();$this->input=new PublicInput147();}}
$publicCi147=(object)['db'=>new PublicDb147()];
require dirname(__DIR__,2).'/helpers/nfse_nacional_helper.php';
