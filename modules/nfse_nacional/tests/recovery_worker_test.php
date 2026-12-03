<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
define('BASEPATH', __DIR__);
require dirname(__DIR__) . '/autoload.php';
function nfse_nacional_scope(): string { return 'company-a'; }
class Nfse_nacional_model { static function json($v): string { return json_encode($v); } }
use NfseNacional\{Recovery,AutomationContext,FiscalStatus};
final class RecoveryDb {
    public array $conditions=[];
    public function __construct(public array $rows) {}
    public function where_in($k,$v):self {$this->conditions[$k]=$v;return $this;}
    public function where($k,$v):self {$this->conditions[$k]=$v;return $this;}
    public function order_by($k,$v):self {return $this;}
    public function limit($n):self {return $this;}
    public function get($t):self {if($t!=='company_a_documents')throw new Exception('Wrong company');return $this;}
    public function result_array():array {return $this->rows;}
}
final class RecoveryModel {
    public $db;public array $rows=[];
    public function __construct(array $rows) {$this->rows=array_column($rows,null,'id');$this->db=new RecoveryDb($rows);}
    public function table($n):string{return 'company_a_'.$n;}
    public function document($id):array{return $this->rows[$id];}
    public function updateDocument($id,$changes):void{$this->rows[$id]=array_replace($this->rows[$id],$changes);}
}
$n=0;function check($ok,$label):void{global $n;if(!$ok)throw new Exception($label);++$n;}
$base=['status'=>'uncertain','attempts'=>1,'invoice_id'=>41,'client_id'=>7,'created_by'=>9,'dps_id'=>'original-dps','request_enc'=>'immutable-request','updated_at'=>gmdate('Y-m-d H:i:s',time()-300),'fiscal_meta_json'=>'{}'];
$rows=[];for($i=1;$i<=6;$i++)$rows[]=array_replace($base,['id'=>$i]);
$rows[1]['fiscal_meta_json']=json_encode(['recovery_next_at'=>time()+600]);
$rows[2]['request_enc']='';
$rows[3]['status']='processing';$rows[3]['updated_at']=gmdate('Y-m-d H:i:s');
$rows[4]['status']='processing';
$model=new RecoveryModel($rows);
$service=new class($model) {
 public array $calls=[];
 function __construct(private $m){}
 function reconcile($id){
  $c=AutomationContext::current();if($c['scope']!=='company-a'||$c['invoice_id']!==41||$c['client_id']!==7||$c['kind']!=='recovery')throw new Exception('Contexto inválido');
  $this->calls[]=$id;
  if($id===1)$this->m->updateDocument($id,['status'=>'authorized','response_enc'=>'official-xml']);
  if($id===5)throw new RuntimeException('Consulta indisponível');
 }
};
(new Recovery($model,$service))->run();
check($service->calls===[1,5,6],'Consulta apenas pendências vencidas, sem interromper a fila após falha');
check($model->rows[1]['status']==='authorized'&&$model->rows[1]['request_enc']==='immutable-request','Autorização preserva XML enviado');
check(FiscalStatus::metadata($model->rows[5])['recovery_checks']===1&&FiscalStatus::metadata($model->rows[5])['recovery_next_at']>=time()+59,'Falha agenda nova consulta com intervalo progressivo');
check(AutomationContext::current()===null,'Contexto empresarial encerrado após exceção');
check($model->db->conditions===['status'=>['uncertain','processing'],'attempts >'=>0],'Cron seleciona apenas documentos com envio iniciado');
echo "OK: $n verificações de recuperação pelo cron, contexto, imutabilidade e reagendamento.\n";
