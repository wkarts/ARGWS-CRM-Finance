<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){exit;}
define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
$checks=0;function check146($value,$message){if(!$value){throw new RuntimeException($message);}++$GLOBALS['checks'];}
function nfse_nacional_scope(){return 'fixture';}function db_prefix(){return 'tenant146_';}
class App_module_migration{}
final class RecoveryDdl146 {
    public bool $db_debug=true;public array $columns=['last_nsu','last_worker_at'];public array $queries=[];public ?string $fail='recovery_code';
    public array $rows=[['last_nsu'=>'24400','status'=>'failed','failures'=>5,'xml'=>'UNCHANGED']];
    function table_exists($name){return $name==='tenant146_nfse_nacional_sync_runs';}
    function field_exists($name,$table){return in_array($name,$this->columns,true);}
    function query($sql){$this->queries[]=$sql;if(!preg_match('/^ALTER TABLE `tenant146_nfse_nacional_sync_runs` ADD COLUMN `(recovery_kind|recovery_code|recovery_version)` VARCHAR\((20|64)\) NOT NULL DEFAULT \'\'$/D',$sql,$m)){throw new RuntimeException('Unexpected SQL');}if($m[1]===$this->fail){return false;}$this->columns[]=$m[1];return true;}
}
$ci=(object)['db'=>new RecoveryDdl146()];function &get_instance(){return $GLOBALS['ci'];}
require dirname(__DIR__).'/migrations/146_version_146.php';$migration=new Migration_Version_146();$before=$ci->db->rows;
try{$migration->up();throw new LogicException('Expected failed DDL');}catch(RuntimeException $e){check146(str_contains($e->getMessage(),'Repita a atualização'),'failure is actionable');}
check146($ci->db->db_debug===true&&$ci->db->rows===$before,'failed DDL restores configuration and preserves all rows');
check146(in_array('recovery_kind',$ci->db->columns,true)&&!in_array('recovery_code',$ci->db->columns,true),'completed DDL retained for retry');
$ci->db->fail=null;$migration->up();check146(count(array_intersect(['recovery_kind','recovery_code','recovery_version'],$ci->db->columns))===3,'retry completes missing columns');
$count=count($ci->db->queries);$migration->up();check146(count($ci->db->queries)===$count&&$ci->db->rows===$before,'migration is idempotent and never resets notes or NSU');
$schema=NfseNacional\SyncQueue::schema()['sync_runs'];foreach(['recovery_kind','recovery_code','recovery_version'] as $column){check146(str_contains($schema,$column),'fresh installs include '.$column);}
echo "OK: $checks verificações da migração aditiva, falha intermediária e repetição sem alterar acervo/NSU.\n";
