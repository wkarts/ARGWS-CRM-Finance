<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){exit;}
define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
function nfse_nacional_scope(){return 'migration149';}function db_prefix(){return 'tenant149_';}
class App_module_migration{}
$checks=0;function check149($yes,$name){if(!$yes){throw new RuntimeException($name);}++$GLOBALS['checks'];}
final class Ddl149 {
 public bool $db_debug=true;public array $fields=[],$queries=[];public bool $requests=false;public ?string $fail='summary_json';
 public array $data=['notes'=>[['xml'=>'preserved']],'nsu'=>['24400'],'packages'=>[['id'=>'old','status'=>'sent']],'links'=>['unchanged']];
 function table_exists($table){return str_ends_with($table,'package_jobs')||($this->requests&&str_ends_with($table,'package_mail_requests'));}
 function field_exists($field,$table){return in_array($field,$this->fields,true);}
 function query($sql){$this->queries[]=$sql;if(preg_match('/^ALTER TABLE `tenant149_nfse_nacional_package_jobs` ADD COLUMN `([^`]+)` /',$sql,$m)){if($this->fail===$m[1]){return false;}$this->fields[]=$m[1];return true;}if(str_starts_with($sql,'CREATE TABLE IF NOT EXISTS `tenant149_nfse_nacional_package_mail_requests`')){if($this->fail==='create'){return false;}$this->requests=true;return true;}throw new RuntimeException('SQL inesperado');}
}
$ci=(object)['db'=>new Ddl149];function &get_instance(){return $GLOBALS['ci'];}
require dirname(__DIR__).'/migrations/149_version_149.php';$mig=new Migration_Version_149;$before=$ci->db->data;
try{$mig->up();throw new LogicException('Falha esperada');}catch(RuntimeException $e){check149(str_contains($e->getMessage(),'Repita'),'DDL parcial informa repetição');}
check149($ci->db->db_debug&&$ci->db->data===$before,'DDL preserva arquivos, notas, NSU e links');
$ci->db->fail=null;$mig->up();$n=count($ci->db->queries);$mig->up();
check149(count($ci->db->queries)===$n&&count($ci->db->fields)===2&&$ci->db->requests,'migração repetível sem SQL destrutivo');
check149($ci->db->data===$before,'dados mantidos após migração repetida');
check149(isset(NfseNacional\PackageQueue::schema()['package_mail_requests']),'instalação nova contém solicitações');
$manifest=json_decode(file_get_contents(dirname(__DIR__).'/multiempresa.json'),true);
foreach(['jobs','items','parts','renders','chunks','links','mail_requests'] as $suffix){check149(in_array('nfse_nacional_package_'.$suffix,$manifest['tables'],true),'manifesto empresarial inclui '.$suffix);}
echo "OK: $checks verificações de atualização aditiva e manifesto empresarial.\n";
