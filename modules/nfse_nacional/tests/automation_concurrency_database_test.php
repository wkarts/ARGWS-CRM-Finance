<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
if (!getenv('NFSE_TEST_MYSQL_PORT')) { echo "PENDENTE: concorrência requer MariaDB local descartável.\n"; exit(2); }
define('BASEPATH', __DIR__);define('APP_ENC_KEY',str_repeat('concurrency-fixture-key',3));
require dirname(__DIR__).'/autoload.php';require __DIR__.'/fixtures/PdoCrm.php';
function &get_instance(){return $GLOBALS['ci'];}
function db_prefix(){return 'cc_';}
function nfse_nacional_scope(){return hash('sha256','database-concurrency-test');}
function get_staff_user_id(){return 7;}
function nfse_nacional_can(string $permission){return true;}
function is_admin(){return true;}
function nfse_nacional_invoice_allowed($id){return true;}
function nfse_nacional_client_allowed($id){return in_array((int)$id,[9,10],true);}
function nfse_nacional_model(){return get_instance()->nfse_nacional_model;}
class App_Model {public $db; public function __construct(){$this->db=get_instance()->db;}}
require dirname(__DIR__).'/models/Nfse_nacional_model.php';
class CcModel extends Nfse_nacional_model {
 public $beforeInvoiceLock=null;
 public function lock(string $name, callable $operation){
  if(str_starts_with($name,'invoice:')&&$this->beforeInvoiceLock){$cb=$this->beforeInvoiceLock;$this->beforeInvoiceLock=null;$cb();}
  if($name!=='invoice:41') return parent::lock($name,$operation);
  $entered=false;
  try {
   return parent::lock($name,static function()use(&$entered,$operation){$entered=true;return $operation();});
  } catch(RuntimeException $e) {
   if(!$entered && $e->getMessage()==='Esta operação já está em andamento. Aguarde e consulte a nota.') {
    $this->db->insert('cc_contention',['invoice_id'=>41]);
   }
   throw $e;
  }
 }
 public function table(string $suffix):string{return 'cc_'.$suffix;}
 public function settings():array{return json_decode($this->db->query('SELECT settings_json FROM cc_config')->row_array()['settings_json'],true);}
 public function prepare(int $id,?string $selection=null,?string $explicitCompetence=null):int{
  $doc=$this->db->where('invoice_id',$id)->where('environment','2')->get('cc_documents')->row_array();if($doc)return (int)$doc['id'];
  $ok=$this->db->insert('cc_documents',['invoice_id'=>$id,'client_id'=>9,'environment'=>'2','status'=>'draft','attempts'=>0]);
  if(!$ok)throw new RuntimeException('Cannot create fixture document');return $this->db->insert_id();
 }
}
class CcService {
 public function __construct(private $m){}
 public function transmit($id){
  $row=$this->m->db->where('id',$id)->get('cc_documents')->row_array();
  if($row['status']==='authorized')return ['status'=>'authorized'];
  $this->m->db->insert('cc_calls',['document_id'=>$id]);usleep(100000);
  $this->m->db->where('id',$id)->update('cc_documents',['status'=>'authorized','attempts'=>1]);return ['status'=>'authorized'];
 }
 public function reconcile($id){return ['status'=>'uncertain'];}
}
function ccSetup():CcModel{
 $db=PdoCrm::connect('nfse_test_concurrency');
 $GLOBALS['ci']=(object)['db'=>$db,'load'=>new class{function model($name){}},'invoices_model'=>new class{
  function get($id){$row=get_instance()->db->where('id',$id)->get('cc_invoices')->row_array();if(!$row)return null;$row['items']=[];return (object)$row;}
 }];
 return new CcModel();
}
$m=ccSetup();$db=$m->db;
foreach($db->query('SHOW TABLES')->result_array() as $row){$db->query('DROP TABLE `'.array_values($row)[0].'`');}
foreach(NfseNacional\Automation::schema()as $name=>$ddl){if(!$db->query('CREATE TABLE `cc_'.$name.'` ('.$ddl.') ENGINE=InnoDB'))throw new RuntimeException('DDL');}
foreach([
 'config'=>'settings_json LONGTEXT NOT NULL',
 'staff'=>'staffid INT PRIMARY KEY, active INT, admin INT',
 'clients'=>'userid INT PRIMARY KEY, company VARCHAR(80), active INT DEFAULT 1',
 'profiles'=>'client_id INT PRIMARY KEY,profile_json TEXT',
 'invoices'=>'id INT PRIMARY KEY,clientid INT,date DATE,datecreated DATETIME,currency INT,subtotal DECIMAL(12,2),discount_total DECIMAL(12,2),total DECIMAL(12,2),status INT,is_recurring_from INT NULL,recurring INT DEFAULT 0',
 'invoice_preferences'=>'invoice_id INT PRIMARY KEY,client_id INT,recipient_selection VARCHAR(64),automation_json TEXT NULL,updated_by INT,updated_at DATETIME',
 'documents'=>"id BIGINT AUTO_INCREMENT PRIMARY KEY,invoice_id INT,client_id INT,environment CHAR(1),status VARCHAR(20),attempts INT,dps_id VARCHAR(50),dps_number INT,request_enc TEXT,replacement_of_id BIGINT NULL,fiscal_meta_json LONGTEXT,UNIQUE(invoice_id,environment)",
 'events'=>'id BIGINT AUTO_INCREMENT PRIMARY KEY,document_id BIGINT',
 'sequences'=>'scope VARCHAR(64) PRIMARY KEY,last_number INT',
 'contention'=>'invoice_id INT',
 'calls'=>'id INT AUTO_INCREMENT PRIMARY KEY,document_id BIGINT'
]as $name=>$ddl){if(!$db->query('CREATE TABLE `cc_'.$name.'` ('.$ddl.') ENGINE=InnoDB'))throw new RuntimeException('DDL');}
$settings=NfseNacional\Config::defaults();$settings['provider']['tax_id']='11222333000181';
foreach(['created','paid']as $type){$settings['automations'][$type]=['mode'=>'all','staff_id'=>'7','delay_minutes'=>'0'];}
$db->insert('cc_config',['settings_json'=>json_encode($settings)]);$db->insert('cc_staff',['staffid'=>7,'active'=>1,'admin'=>1]);
$db->insert('cc_clients',['userid'=>9,'company'=>'Cliente A']);$db->insert('cc_clients',['userid'=>10,'company'=>'Cliente B']);
$db->insert('cc_invoices',['id'=>41,'clientid'=>9,'date'=>'2026-11-01','datecreated'=>'2026-11-01 12:00:00','currency'=>1,'subtotal'=>'100.00','discount_total'=>'0.00','total'=>'100.00','status'=>1]);
$db->insert('cc_invoice_preferences',['invoice_id'=>41,'client_id'=>9,'recipient_selection'=>'','automation_json'=>json_encode(NfseNacional\AutomationPolicy::modesForTrigger('created'))]);
$a=new NfseNacional\Automation($m,new CcService($m));$a->enqueue(41,'created');$a->enqueue(41,'paid');
if($db->count_all_results('cc_automation_jobs')!==1)throw new RuntimeException('Partial invoice must not schedule paid rule');
$db->where('id',41)->update('cc_invoices',['status'=>2]);$a->enqueue(41,'paid');$a->enqueue(41,'created');
// Preserve the old concurrent-queue regression using a pre-existing obsolete payment job.
$legacyJob=$db->where('invoice_id',41)->get('cc_automation_jobs')->row_array();unset($legacyJob['id']);$legacyJob['trigger_event']='paid';$legacyJob['explicit_selection']=0;$db->insert('cc_automation_jobs',$legacyJob);
if($db->count_all_results('cc_automation_jobs')!==2)throw new RuntimeException('Independent idempotent rules');
// Separate workers and separate PDO connections compete for the real MySQL locks.
$pids=[];
for($i=0;$i<3;$i++){
 $pid=pcntl_fork();if($pid===0){$child=ccSetup();(new NfseNacional\Automation($child,new CcService($child)))->run();exit(0);}$pids[]=$pid;
}
foreach($pids as $pid){pcntl_waitpid($pid,$status);if(!pcntl_wifexited($status)||pcntl_wexitstatus($status)!==0)throw new RuntimeException('Worker failure');}
$m=ccSetup();$db=$m->db;
// The obsolete job may briefly own the non-blocking invoice lock. Only a
// recorded lock collision and an untouched pending job justify one more tick.
if($db->count_all_results('cc_calls')===0){
 $jobs=array_column($db->get('cc_automation_jobs')->result_array(),'status','trigger_event');
 if($db->count_all_results('cc_contention')===0 || $db->count_all_results('cc_documents')!==0
  || count($jobs)!==2 || $jobs['created']!=='pending' || $jobs['paid']!=='cancelled') {
  throw new RuntimeException('No transmission without proven contention on the pending invoice');
 }
 (new NfseNacional\Automation($m,new CcService($m)))->run();
}
if($db->count_all_results('cc_calls')!==1)throw new RuntimeException('Exactly one external transmission under concurrent rules/workers');
$states=array_column($db->get('cc_automation_jobs')->result_array(),'status');
if(!in_array('issued',$states,true)||count(array_intersect($states,['issued','skipped','cancelled']))!==2)throw new RuntimeException('Obsolete rule must close without a second transmission');
(new NfseNacional\Automation($m,new CcService($m)))->run();
if($db->count_all_results('cc_calls')!==1)throw new RuntimeException('Repeated worker must not retransmit');
$invoice = ['id'=>42,'clientid'=>9,'date'=>'2026-11-01','datecreated'=>'2026-11-01 12:00:00','currency'=>1,'subtotal'=>'100.00','discount_total'=>'0.00','total'=>'100.00','status'=>2];
$db->insert('cc_invoices',$invoice);
$db->insert('cc_invoice_preferences',['invoice_id'=>42,'client_id'=>9,'recipient_selection'=>'','automation_json'=>json_encode(NfseNacional\AutomationPolicy::modesForTrigger('created'))]);
$draftId=$m->prepare(42);
$db->where('id',$draftId)->update('cc_documents',['status'=>'rejected','dps_id'=>'DPS-LOCAL-42','dps_number'=>42]);
$db->insert('cc_events',['document_id'=>$draftId]);
$db->insert('cc_sequences',['scope'=>'reserved','last_number'=>42]);
$a=new NfseNacional\Automation($m,new CcService($m));$a->enqueue(42,'created');$a->enqueue(42,'paid');
$legacyJob=$db->where('invoice_id',42)->get('cc_automation_jobs')->row_array();unset($legacyJob['id']);$legacyJob['trigger_event']='paid';$legacyJob['explicit_selection']=0;$db->insert('cc_automation_jobs',$legacyJob);
$db->where('invoice_id',42)->where('trigger_event','created')->update('cc_automation_jobs',['document_id'=>$draftId]);
$db->insert('cc_documents',['invoice_id'=>42,'client_id'=>9,'environment'=>'1','status'=>'draft','attempts'=>0]);
$testRow=$db->where('id',$draftId)->get('cc_documents')->row_array();
if (!Nfse_nacional_model::canDeleteLocalDraft($testRow)) throw new RuntimeException('Reserved, invalid local draft must be deletable');
foreach ([
 ['attempts'=>1,'status'=>'rejected'],['status'=>'uncertain'],['status'=>'processing'],['status'=>'authorized'],
 ['request_enc'=>'encrypted'],['response_enc'=>'encrypted'],['fiscal_meta_json'=>'{"transmission_diagnostic":{"http_status":400}}'],
 ['fiscal_meta_json'=>'{malformed'],['replacement_of_id'=>99],
]as $evidence) if(Nfse_nacional_model::canDeleteLocalDraft(array_replace($testRow,$evidence)))throw new RuntimeException('Fiscal evidence must not be discarded: '.json_encode($evidence));

$db->where('id',$draftId)->update('cc_documents',['attempts'=>1]);
try {$m->deleteDraft($draftId);throw new LogicException('Expected blocking');}catch(RuntimeException $expected){}
$db->where('id',$draftId)->update('cc_documents',['attempts'=>0]);
$db->failOn='DELETE FROM `cc_documents`';
try {$m->deleteDraft($draftId);throw new LogicException('Expected failed transaction');}catch(RuntimeException $expected){}
if($db->where('id',$draftId)->count_all_results('cc_documents')!==1||$db->where('document_id',$draftId)->count_all_results('cc_events')!==1
 || $db->where('invoice_id',42)->where('status','pending')->count_all_results('cc_automation_jobs')!==2)
 throw new RuntimeException('Failed discard did not roll back jobs, events and document');

$discard = ccSetup();
$m->beforeInvoiceLock=static function()use($discard,$draftId){if($discard->deleteDraft($draftId)!==9)throw new RuntimeException('Wrong client');};
$a->run();
if($db->count_all_results('cc_calls')!==1 || $db->where('id',$draftId)->count_all_results('cc_documents')!==0
 || $db->where('document_id',$draftId)->count_all_results('cc_events')!==0
 || $db->where('invoice_id',42)->where('status','cancelled')->count_all_results('cc_automation_jobs')!==2
 || $db->where('invoice_id',42)->where('environment','1')->count_all_results('cc_documents')!==1
 || $db->where('id',42)->count_all_results('cc_invoices')!==1
 || (int)$db->get('cc_sequences')->row_array()['last_number']!==42)
 throw new RuntimeException('Discard must stop stale worker and preserve invoice, sequence, and other environment');
$new=$m->prepare(42);
if($new===$draftId || $db->where('id',$new)->count_all_results('cc_documents')!==1) throw new RuntimeException('Intentional manual recreation did not work');
$db->insert('cc_invoices',array_replace($invoice,['id'=>43]));
$db->insert('cc_invoice_preferences',['invoice_id'=>43,'client_id'=>9,'recipient_selection'=>'','automation_json'=>json_encode(NfseNacional\AutomationPolicy::modesForTrigger('paid'))]);
$rejectedId=$m->prepare(43);
$diagnostic=json_encode(['transmission_diagnostic'=>['http_status'=>400,'uncertain'=>false,'errors'=>[['code'=>'E0039','message'=>'Rejeição fiscal sintética']]]]);
$db->where('id',$rejectedId)->update('cc_documents',['status'=>'rejected','attempts'=>1,'request_enc'=>'synthetic-rejected-request',
 'dps_id'=>NfseNacional\DpsBuilder::identifier(['municipality_code'=>'3550308','tax_id'=>'11222333000181'],'1','43'),'fiscal_meta_json'=>$diagnostic]);
$a->enqueue(43,'paid');$db->where('invoice_id',43)->update('cc_automation_jobs',['document_id'=>$rejectedId,'status'=>'review']);
$second=PdoCrm::connect('nfse_test_concurrency');$lookups=0;
$verifyAbsence=static function(array $snapshot)use($second,$rejectedId,&$lookups):bool{
 ++$lookups;
 foreach(['invoice:43','document:'.$rejectedId]as $name){
  $key='nfse:'.substr(hash('sha256',nfse_nacional_scope().':'.$name),0,56);
  $result=$second->query('SELECT GET_LOCK(?,0) AS acquired',[$key])->row_array();
  if((int)$result['acquired']!==0)throw new LogicException('Discard lookup was not protected from a second connection');
 }
 return true;
};
$db->failOn='DELETE FROM `cc_documents`';
try{$m->deleteDraft($rejectedId,$verifyAbsence);throw new LogicException('Expected rejected discard rollback');}catch(RuntimeException $expected){}
if($db->where('id',$rejectedId)->count_all_results('cc_documents')!==1
 || $db->where('invoice_id',43)->where('status','review')->count_all_results('cc_automation_jobs')!==1)throw new RuntimeException('Rejected discard rollback lost fiscal state or jobs');
if($m->deleteDraft($rejectedId,$verifyAbsence)!==9 || $lookups!==2
 || $db->where('id',$rejectedId)->count_all_results('cc_documents')!==0
 || $db->where('invoice_id',43)->where('status','cancelled')->count_all_results('cc_automation_jobs')!==1
 || (int)$db->get('cc_sequences')->row_array()['last_number']!==42)throw new RuntimeException('Rejected discard failed to preserve sequence/cancel pending job');
echo "OK: rejeição definitiva excluída após verificação interna; locks de fatura/documento bloqueiam segunda conexão durante consulta; rollback e filas confirmados em MariaDB real.\n";
echo "OK: rascunho local inválido reservado removido; tentativa fiscal preservada; falha de exclusão revertida; segunda conexão cancela após seleção da fila sem POST; fatura, ambiente paralelo e numeração preservados.\n";
echo "OK: dois tipos ativos, pagamento parcial, três workers concorrentes, uma transmissão simulada e pendências encerradas; bloqueios e índices em MariaDB real.\n";

// Real preference persistence and native ancestry, independent of the customer's default recipient.
$m=ccSetup();$db=$m->db;$GLOBALS['ci']->nfse_nacional_model=$m;
require dirname(__DIR__).'/helpers/nfse_nacional_invoice_recipient_helper.php';
require dirname(__DIR__).'/helpers/nfse_nacional_automation_helper.php';
$db->insert('cc_invoices',array_replace($invoice,['id'=>44]));
$legacyModes=['created'=>'enabled','paid'=>'enabled'];
$db->insert('cc_invoice_preferences',['invoice_id'=>44,'client_id'=>9,'recipient_selection'=>'','automation_json'=>json_encode($legacyModes)]);
$beforeConflictCalls=$db->count_all_results('cc_calls');$a=new NfseNacional\Automation($m,new CcService($m));
$a->enqueue(44,'created');$a->enqueue(44,'paid');$a->run();
if($db->where('invoice_id',44)->where('status','blocked')->count_all_results('cc_automation_jobs')!==2
 ||$db->count_all_results('cc_calls')!==$beforeConflictCalls||$m->invoiceAutomationModes(44,9)!==$legacyModes)throw new RuntimeException('Legacy dual choices must remain stored and blocked without transmission');
try{$m->saveInvoiceAutomationModes(44,9,$legacyModes);throw new LogicException('Expected exclusive backend validation');}catch(InvalidArgumentException $expected){}
$ambiguousPayload=['data'=>['clientid'=>9,'nfse_nacional_recipient_scope'=>nfse_nacional_scope(),'nfse_nacional_automation_trigger'=>'inherit']];
try{nfse_nacional_automation_before_added($ambiguousPayload);throw new LogicException('Expected inherited overlap rejection');}catch(RuntimeException $expected){}
$m->saveInvoiceAutomationModes(44,9,NfseNacional\AutomationPolicy::modesForTrigger('paid'));
$db->where('invoice_id',44)->update('cc_automation_jobs',['due_at'=>'2020-01-01 00:00:00']);$a->run();
if($db->where('invoice_id',44)->where('trigger_event','created')->where('status','cancelled')->count_all_results('cc_automation_jobs')!==1
 ||$db->where('invoice_id',44)->where('trigger_event','paid')->where('status','issued')->count_all_results('cc_automation_jobs')!==1
 ||$db->count_all_results('cc_calls')!==$beforeConflictCalls+1)throw new RuntimeException('Single paid choice must cancel creation and issue exactly once');
echo "OK: escolha exclusiva persistida, herança ambígua recusada, legado preservado/bloqueado e liberação apenas do pagamento em MariaDB real.\n";
foreach([101=>[9,null],102=>[9,101],103=>[9,101],104=>[10,101],105=>[9,102],106=>[9,null]]as $id=>$family){
 $db->insert('cc_invoices',array_replace($invoice,['id'=>$id,'clientid'=>$family[0],'status'=>1,'is_recurring_from'=>$family[1]]));
}
$paidOnly=['created'=>'disabled','paid'=>'enabled'];
$createdOnly=['created'=>'enabled','paid'=>'disabled'];
$db->insert('cc_invoice_preferences',['invoice_id'=>101,'client_id'=>9,'recipient_selection'=>'recipient:11','automation_json'=>json_encode($paidOnly),'updated_by'=>7,'updated_at'=>'2026-11-24 10:00:00']);
$m->inheritRecurringInvoicePreferences(102);$m->inheritRecurringInvoicePreferences(102);$m->inheritRecurringInvoicePreferences(105);
nfse_nacional_automation_recurring_created(['original_invoice'=>['id'=>99999,'clientid'=>99999],'new_invoice_id'=>105]);
if($m->invoiceRecipientSelection(102,9)!=='recipient:11'||$m->invoiceAutomationModes(102,9)!==$paidOnly
 ||$m->invoiceRecipientSelection(105,9)!=='recipient:11'||$m->invoiceAutomationModes(105,9)!==$paidOnly)throw new RuntimeException('Recurrence did not retain recipient and both independent rules');
$db->insert('cc_invoice_preferences',['invoice_id'=>103,'client_id'=>9,'recipient_selection'=>'recipient:12','automation_json'=>json_encode($createdOnly),'updated_by'=>7,'updated_at'=>'2026-11-24 10:00:00']);
$m->inheritRecurringInvoicePreferences(103);
if($m->invoiceRecipientSelection(103,9)!=='recipient:12'||$m->invoiceAutomationModes(103,9)!==$createdOnly)throw new RuntimeException('Recurring hook overwrote an explicit child preference');
try{$m->inheritRecurringInvoicePreferences(104);throw new LogicException('Expected customer isolation');}catch(RuntimeException $expected){}
if($db->where('invoice_id',104)->count_all_results('cc_invoice_preferences')!==0)throw new RuntimeException('Cross-customer preference was inherited');
$callsBefore=$db->count_all_results('cc_calls');$a=new NfseNacional\Automation($m,new CcService($m));
$a->enqueue(102,'created');$a->enqueue(102,'paid');
if($db->where('invoice_id',102)->count_all_results('cc_automation_jobs')!==0)throw new RuntimeException('Disabled creation/partial payment scheduled a job');
$db->where('id',102)->update('cc_invoices',['status'=>2]);$a->enqueue(102,'paid');$a->run();
$paidJob=$db->where('invoice_id',102)->get('cc_automation_jobs')->row_array();
if($paidJob['status']!=='issued'||$paidJob['recipient_selection']!=='recipient:11'||$paidJob['trigger_event']!=='paid')throw new RuntimeException('Paid recurrence lost recipient/rule');
$a->enqueue(103,'created');$a->run();
$createdJob=$db->where('invoice_id',103)->get('cc_automation_jobs')->row_array();
if($createdJob['status']!=='issued'||$createdJob['recipient_selection']!=='recipient:12'||$createdJob['trigger_event']!=='created')throw new RuntimeException('Created recurrence lost independent recipient/rule');
if($db->count_all_results('cc_calls')!==$callsBefore+2)throw new RuntimeException('Recurring rules issued duplicate documents');
$payload=['data'=>['clientid'=>9,'nfse_nacional_recipient_scope'=>nfse_nacional_scope(),'nfse_nacional_automation_trigger'=>'paid']];
$stripped=nfse_nacional_automation_before_added($payload);
if(isset($stripped['data']['nfse_nacional_automation_trigger']))throw new RuntimeException('Exclusive fiscal control leaked to native INSERT');
nfse_nacional_automation_created(106);
if($m->invoiceAutomationModes(106,9)!==$paidOnly)throw new RuntimeException('Native creation hook did not persist both selections');
echo "OK: recorrências preservam tomador, regras independentes e descendentes; preferência explícita não é sobrescrita; outro cliente bloqueado; criação e quitação produzem uma emissão simulada por fatura.\n";

class App_module_migration {}
require dirname(__DIR__).'/migrations/097_version_097.php';
$legacy='cc_nfse_nacional_invoice_preferences';
$db->query('CREATE TABLE `'.$legacy.'` (invoice_id INT PRIMARY KEY,client_id INT,recipient_selection VARCHAR(64),updated_by INT,updated_at DATETIME)');
$legacyRow=['invoice_id'=>901,'client_id'=>9,'recipient_selection'=>'recipient:91','updated_by'=>7,'updated_at'=>'2026-11-24 10:00:00'];$db->insert($legacy,$legacyRow);
$db->failOn='ADD COLUMN';
try{(new Migration_Version_097())->up();throw new LogicException('Expected interrupted migration');}catch(RuntimeException $expected){}
if($db->where('invoice_id',901)->get($legacy)->row_array()!==$legacyRow)throw new RuntimeException('Interrupted migration modified previous recipient');
(new Migration_Version_097())->up();(new Migration_Version_097())->up();
$migrated=$db->where('invoice_id',901)->get($legacy)->row_array();
if(!array_key_exists('automation_json',$migrated)||$migrated['automation_json']!==null||array_diff_assoc($legacyRow,$migrated))throw new RuntimeException('Resumed migration did not preserve original preference');
echo "OK: migração 097 interrompida e retomada, repetida sem duplicar coluna, preserva o tomador anterior e não habilita novas regras automaticamente.\n";
