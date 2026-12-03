<?php
declare(strict_types=1);
define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
class MonthlyMigrationDb {public bool $db_debug=true;public string $database='offline';public string $hostname='loopback';public array $ddl=[];public bool $fail=false;public function query($sql){$this->ddl[]=$sql;return !$this->fail;}}
$ci=(object)['db'=>new MonthlyMigrationDb()];$prefix='monthly_schema_';
function &get_instance(){return $GLOBALS['ci'];}function db_prefix(){return $GLOBALS['prefix'];}function is_staff_logged_in(){return false;}
require dirname(__DIR__).'/helpers/nfse_nacional_helper.php';
class App_module_migration{}
require dirname(__DIR__).'/migrations/122_version_122.php';
$n=0;function verify($b,$s){if(!$b){throw new RuntimeException($s);}++$GLOBALS['n'];}
$m=new Migration_Version_122();$m->up();$m->up();verify(count($ci->db->ddl)===2&&str_contains($ci->db->ddl[0],'CREATE TABLE IF NOT EXISTS `monthly_schema_nfse_nacional_monthly_closings`'),'Schema repetível no prefixo da empresa');
verify(str_contains($ci->db->ddl[0],'UNIQUE KEY monthly_identity(issuer_tax_id,environment,month)'),'Identidade mensal única por emitente/ambiente/competência');
verify(!preg_match('/\b(?:INSERT|UPDATE|DELETE|DROP|ALTER)\b/',$ci->db->ddl[0])&&$ci->db->db_debug,'Migração não altera documentos nem configuração');
$ci->db->fail=true;try{$m->up();throw new LogicException('must reject');}catch(RuntimeException $e){verify($ci->db->db_debug,'Restaura estado do driver em falha');}$ci->db->fail=false;
verify(!nfse_nacional_can('accounting_send'),'Sem sessão não há permissão de envio');
use NfseNacional\AutomationContext;
$c=['kind'=>'monthly_accounting','scope'=>nfse_nacional_scope(),'staff_id'=>7,'company_id'=>'standalone','organization_id'=>'','invoice_id'=>0,'client_id'=>0];
AutomationContext::run($c,function(){foreach(['view','national_view','national_sync','report_package','report_export','accounting_send'] as $cap){verify(nfse_nacional_can($cap),'Permissão limitada do fechamento: '.$cap);}foreach(['create','transmit','cancel','settings','send','substitute'] as $cap){verify(!nfse_nacional_can($cap),'Fechamento não obtém operação fiscal: '.$cap);}});
verify(AutomationContext::current()===null&&!nfse_nacional_can('accounting_send'),'Delegação termina sem ampliar acesso da sessão');
$helper=file_get_contents(dirname(__DIR__).'/helpers/nfse_nacional_automation_helper.php');$entry=file_get_contents(dirname(__DIR__).'/nfse_nacional.php');
verify(str_contains($entry,"hooks()->add_action('after_cron_run', 'nfse_nacional_monthly_cron')")&&str_contains($helper,'new \\NfseNacional\\MonthlyAutomation($model)'),'Cron nativo chama a fila mensal');
// Native CI uses one mutable query builder. A settings read inside an open chain corrupts both queries.
final class MonthlyQueryOrderDb {
 public bool $open=false;public function table_exists($table){return true;}
 public function select($s){$this->open=true;return $this;}public function where(...$a){$this->open=true;return $this;}public function order_by(...$a){return $this;}public function limit(...$a){return $this;}
 public function get($table){$this->open=false;return new class{public function result_array(){return [];}};}
}
$historyModel=new class {
 public $db;public function __construct(){$this->db=new MonthlyQueryOrderDb();}
 public function settings(){if($this->db->open){throw new RuntimeException('Reentrant query builder');}return ['provider'=>['tax_id'=>'11222333000181']];}
};
verify((new \NfseNacional\MonthlyAutomation($historyModel))->history()===[]&&!$historyModel->db->open,'Histórico resolve emitente antes de abrir query builder compartilhado');
echo "OK: $n verificações de migração, delegação do cron, isolamento e ausência de permissão fiscal.\n";
