<?php
declare(strict_types=1);define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
class AdminController { public $input,$load; }
function is_staff_logged_in(){return true;}function is_admin(){return true;}function &get_instance(){return $GLOBALS['model'];}function db_prefix(){return 'page_';}function show_404(){throw new RuntimeException('404');}function access_denied($v){throw new RuntimeException('denied');}
require dirname(__DIR__).'/controllers/Nfse_nacional.php';
$ref=new ReflectionClass(Nfse_nacional::class);$page=$ref->newInstanceWithoutConstructor();
$page->input=new class{public array $query=[];function method(){return 'get';}function get($k){return $this->query[$k]??null;}};
$page->load=new class{public array $data=[];function view($name,$data){$this->data=$data;}};
$model=new class{public $db;function __construct(){$this->db=new class{function __call($name,$args){return $this;}function count_all_results($v){return 0;}function result_array(){return [];}};}function settings(){return ['provider'=>['tax_id'=>'11222333000181'],'automations'=>['paid'=>['mode'=>'selected','delay_minutes'=>0,'trigger'=>'paid'],'created'=>['mode'=>'selected','delay_minutes'=>30,'trigger'=>'created']]];}function table($v){return 'page_'.$v;}};
$ref->getProperty('fiscal')->setValue($page,$model);
$page->automation();if(($page->load->data['job_status']??null)!==''){throw new RuntimeException('Missing optional filter must not raise HTTP 500');}
$page->input->query=['job_status'=>['bad']];$page->automation();if($page->load->data['job_status']!==''){throw new RuntimeException('Array filter must be ignored');}
$page->input->query=['job_status'=>'pending'];$page->automation();if($page->load->data['job_status']!=='pending'){throw new RuntimeException('Valid queue filter must persist');}
echo "OK: 3 verificações da rota real de automações sem filtro, filtro inválido e filtro válido.\n";
