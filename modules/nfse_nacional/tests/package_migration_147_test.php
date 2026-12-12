<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
function nfse_nacional_scope(){return 'fixture147';}function db_prefix(){return 'tenant147_';}
class App_module_migration{}
final class PackageDdl147 {
    public bool $db_debug=true;public array $columns=[];public array $queries=[];public bool $links=false;public ?string $fail='retention_days';public string $sizeType='int';
    public array $data=['notes'=>[['id'=>1,'xml'=>'PRESERVADO']], 'sync'=>[['last_nsu'=>'24400']], 'jobs'=>[['id'=>'old','status'=>'sent','chunks'=>'ORIGINAL']]];
    function table_exists($name){return str_ends_with($name,'package_links')?$this->links:in_array($name,['tenant147_nfse_nacional_package_jobs','tenant147_nfse_nacional_package_parts','tenant147_nfse_nacional_accounting_deliveries'],true);}
    function field_exists($name,$table){return in_array($name,$this->columns[$table]??[],true);}
    function field_data($table){return [(object)['name'=>'package_size','type'=>$this->sizeType]];}
    function query($sql){$this->queries[]=$sql;if(preg_match('/^ALTER TABLE `([^`]+)` ADD COLUMN `([^`]+)` /',$sql,$m)){if($this->fail===$m[2]){return false;}$this->columns[$m[1]][]=$m[2];return true;}if(str_starts_with($sql,'CREATE TABLE IF NOT EXISTS `tenant147_nfse_nacional_package_links`')){$this->links=true;return true;}if(str_ends_with($sql,'MODIFY COLUMN `package_size` BIGINT UNSIGNED NOT NULL')){if($this->fail==='package_size'){return false;}$this->sizeType='bigint';return true;}throw new RuntimeException('SQL inesperado: '.$sql);}
}
$ci=(object)['db'=>new PackageDdl147()];function &get_instance(){return $GLOBALS['ci'];}
require dirname(__DIR__).'/migrations/147_version_147.php';$m=new Migration_Version_147();$before=$ci->db->data;$checks=0;
function check147($ok,$label){if(!$ok){throw new RuntimeException($label);}++$GLOBALS['checks'];}
try{$m->up();throw new LogicException('Falha esperada');}catch(RuntimeException $error){check147(str_contains($error->getMessage(),'Repita'),'falha de DDL orienta repetição');}
check147($ci->db->db_debug&&$ci->db->data===$before,'DDL parcial preserva dados e restaura debug');
$ci->db->fail=null;$m->up();check147($ci->db->links&&count($ci->db->columns['tenant147_nfse_nacional_package_jobs'])===3,'retoma migração incompleta');
$n=count($ci->db->queries);$m->up();check147(count($ci->db->queries)===$n&&$ci->db->data===$before,'migração idempotente sem alterar jobs, notas e NSU');
check147(str_contains(NfseNacional\PackageQueue::schema()['package_jobs'],"DEFAULT 'attachment'"),'jobs anteriores permanecem no fluxo de anexo');
check147(str_contains(NfseNacional\PackageQueue::schema()['package_parts'],"DEFAULT 'db'"),'partes anteriores continuam legíveis');
check147($ci->db->sizeType==='bigint' && str_contains(NfseNacional\MonthlyDelivery::schema()['accounting_deliveries'],'`package_size` BIGINT UNSIGNED'),'histórico aceita soma de partes superior a 4 GiB');
$ci->db->sizeType='int';$ci->db->fail='package_size';
try{$m->up();throw new LogicException('Falha esperada na ampliação');}catch(RuntimeException $error){check147($ci->db->db_debug&&$ci->db->data===$before,'falha na ampliação preserva registros e debug');}
$ci->db->fail=null;$m->up();check147($ci->db->sizeType==='bigint'&&$ci->db->data===$before,'ampliação pode ser repetida sem perder histórico');
echo "OK: $checks verificações da migração de links sem perda de dados.\n";
