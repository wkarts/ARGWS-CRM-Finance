<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
define('BASEPATH', __DIR__);
class AdminController { public $input; public $output; public $load; }
function is_staff_logged_in(){ return true; }
function is_admin(){ return false; }
function staff_can($action,$feature){ return $GLOBALS['printAllowed']; }
function access_denied($name){ throw new RuntimeException('DENIED'); }
function show_error($message,$status){ throw new RuntimeException('HTTP '.$status); }
function html_escape($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function admin_url($p){return 'https://crm.example.test/admin/'.$p;}
require dirname(__DIR__).'/controllers/Nfse_nacional.php';
$checks=0;
function printCheck($ok,$msg){if(!$ok)throw new RuntimeException($msg);++$GLOBALS['checks'];}
function printFixture($status='authorized',$verb='GET',$allowed=true){
 $GLOBALS['printAllowed']=$allowed;
 $c=(new ReflectionClass(Nfse_nacional::class))->newInstanceWithoutConstructor();
 $c->input=new class($verb){function __construct(private $verb){}function method(){return $this->verb;}};
 $c->output=new class{public array $headers=[];function set_header($h){$this->headers[]=$h;return $this;}};
 $c->load=new class{public string $html='';function view($name,$data){extract($data);ob_start();require dirname(__DIR__).'/views/print_document.php';$this->html=ob_get_clean();}};
 $model=new class($status){public int $reads=0;function __construct(private $status){}function document($id){++$this->reads;if($this->status==='foreign')throw new RuntimeException('DENIED');return ['id'=>$id,'status'=>$this->status,'access_key'=>$this->status==='no-key'?null:'test'];}};
 (new ReflectionProperty(Nfse_nacional::class,'fiscal'))->setValue($c,$model);
 return [$c,$model];
}
foreach(['authorized','cancelled'] as $state){[$c,$m]=printFixture($state);$c->print_document(77);printCheck(str_contains($c->load->html,'preview/77')&&str_contains($c->load->html,'download/77/pdf')&&str_contains($c->load->html,'pdf.print()'),'print workspace uses authorized PDF and print control');printCheck(in_array('Cache-Control: no-store, private, max-age=0',$c->output->headers),'private print workspace is not cached');}
foreach(['draft','uncertain','rejected','no-key','foreign'] as $state){[$c,$m]=printFixture($state);$rejected=false;try{$c->print_document(77);}catch(RuntimeException $e){$rejected=true;}printCheck($rejected&&$c->load->html==='','unofficial or inaccessible document does not render print workspace');}
foreach([['POST',true],['GET',false]] as [$verb,$allowed]){[$c,$m]=printFixture('authorized',$verb,$allowed);$rejected=false;try{$c->print_document(77);}catch(RuntimeException $e){$rejected=true;}printCheck($rejected&&$m->reads===0,'method and permission validated before reading document');}
echo "OK: $checks verificações da impressão, acesso fiscal, método e documento oficial. Sem PDF ou impressão reais.\n";
