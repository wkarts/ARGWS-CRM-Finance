<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "Habilite pdo_sqlite para a regressão SQL do pacote mensal.\n"); exit(2); }
define('BASEPATH', __DIR__.'/fixtures/codeigniter-3.1.13/system/');
define('APP_ENC_KEY', 'synthetic-accounting-regression-only-151');
function log_message(...$args) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function remove_invisible_characters($s, $url=true) { return $s; }
function db_prefix() { return $GLOBALS['prefix151']; }
function &get_instance() { return $GLOBALS['app151']; }
function get_staff_user_id() { return 7; }
function is_staff_logged_in() { return true; }
function is_admin() { return true; }
function get_option($name) { return ['company_vat'=>$GLOBALS['issuer151'],'companyname'=>'Empresa sintética'][$name] ?? ''; }
require BASEPATH.'database/DB_driver.php';
require BASEPATH.'database/DB_query_builder.php';
class CI_DB extends CI_DB_query_builder {}
require BASEPATH.'database/drivers/pdo/pdo_driver.php';
require BASEPATH.'database/drivers/pdo/subdrivers/pdo_sqlite_driver.php';
final class AccountingSql151 extends CI_DB_pdo_sqlite_driver {
    // SQLite otherwise treats unknown double-quoted identifiers as string literals.
    protected $_escape_char='`';
    public array $observed=[];
    public function query($sql,$binds=false,$return_object=null) {
        $this->observed[]=$sql;
        return parent::query($sql,$binds,$return_object);
    }
}
class App_Model { public $db; function __construct() { $this->db=$GLOBALS['app151']->db; } }
class AdminController { public $input,$load; }
$root=getenv('NFSE_TEST_MODULE_ROOT') ?: dirname(__DIR__);
require $root.'/autoload.php';
require $root.'/helpers/nfse_nacional_helper.php';
require $root.'/models/Nfse_nacional_model.php';
require $root.'/controllers/Nfse_nacional.php';
function admin_url($s='') { return 'https://crm.example.invalid/tenant/admin/'.$s; }
function form_open($action,$attrs=[]) { return '<form>'; }
function form_close() { return '</form>'; }
function init_head() {
    echo '<head><script>app.version = 341;';
    // Host header adapter: a real SQL read on the same connection after the
    // controller. Before the fix, leaked package filters make this read fail.
    $options=$GLOBALS['app151']->db->select('name,value')->get(db_prefix().'options')->result_array();
    echo 'app.options = '.json_encode($options).';</script></head><body>';
}
function init_tail() { echo '</body>'; }
$checks=0;
function sqlCheck151(bool $ok,string $label): void { if(!$ok){throw new RuntimeException($label);}++$GLOBALS['checks']; }
function sqlSnapshot151(AccountingSql151 $db): array {
    $tables=$db->conn_id->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    $snapshot=[];foreach($tables as $table){$snapshot[$table]=$db->conn_id->query('SELECT * FROM `'.$table.'` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);}return $snapshot;
}
function sqlFixture151(int $mode,string $scenario,string $delivery,string $prefix,string $issuer): array {
    $GLOBALS['prefix151']=$prefix;$GLOBALS['issuer151']=$issuer;
    $db=new AccountingSql151(['dsn'=>'sqlite::memory:','database'=>'fixture','hostname'=>'localhost','db_debug'=>false,'save_queries'=>false,'options'=>[PDO::ATTR_ERRMODE=>$mode]]);
    $db->initialize();$GLOBALS['app151']=(object)['db'=>$db];
    $tables=[
        'settings'=>'id INTEGER PRIMARY KEY,settings_json TEXT,certificate_enc TEXT',
        'package_jobs'=>'id TEXT,scope TEXT,issuer_tax_id TEXT,staff_id INTEGER,filters_json TEXT,delegation_hash TEXT,delivery_mode TEXT,expires_at TEXT,created_at TEXT,status TEXT,summary_json TEXT,rendered_count INTEGER,document_count INTEGER,prepared_count INTEGER,part_count INTEGER,sent_count INTEGER,retention_days INTEGER,mail_request_id TEXT,recipients_enc TEXT,error_message TEXT',
        'package_parts'=>'job_id TEXT,part_number INTEGER,byte_size INTEGER,document_count INTEGER,status TEXT,delivery_id INTEGER',
        'package_renders'=>'job_id TEXT,chunk_number INTEGER',
        'accounting_deliveries'=>'id INTEGER,issuer_tax_id TEXT,month TEXT,environment TEXT,direction TEXT,format TEXT,status TEXT,created_at TEXT,sent_at TEXT,document_count INTEGER,package_size INTEGER,file_name TEXT,recipients_enc TEXT,delivery_mode TEXT,link_expires_at TEXT',
        'national_documents'=>'id INTEGER,xml_enc TEXT,nsu TEXT',
        'national_sync'=>'id INTEGER,last_nsu TEXT',
    ];
    foreach($tables as $table=>$ddl){$db->query('CREATE TABLE `'.$prefix.'nfse_nacional_'.$table.'` ('.$ddl.')');}
    $db->query('CREATE TABLE `'.$prefix.'options` (name TEXT,value TEXT)');
    $settings=\NfseNacional\Config::defaults();$settings['provider']['tax_id']=$issuer;$settings['environment']='1';$settings['package_delivery']=$delivery;
    $db->insert($prefix.'nfse_nacional_settings',['id'=>1,'settings_json'=>json_encode($settings),'certificate_enc'=>'']);
    $db->insert($prefix.'options',['name'=>'test','value'=>'ok']);
    $db->insert($prefix.'nfse_nacional_national_documents',['id'=>1,'xml_enc'=>'unchanged-original-archive','nsu'=>'24440']);
    $db->insert($prefix.'nfse_nacional_national_sync',['id'=>1,'last_nsu'=>'24440']);
    $model=new Nfse_nacional_model();$GLOBALS['app151']->nfse_nacional_model=$model;
    $GLOBALS['app151']->security=new class { function get_csrf_token_name(){return 'csrf';} function get_csrf_hash(){return 'synthetic';} };
    $filters=\NfseNacional\MonthlyPackage::filters(['environment'=>'1','month'=>(new DateTimeImmutable('first day of previous month',new DateTimeZone('America/Bahia')))->format('Y-m'),'direction'=>'both','format'=>'both','report_type'=>'synthetic']);
    $id=str_repeat('a',32);
    $job=['id'=>$id,'scope'=>nfse_nacional_scope(),'issuer_tax_id'=>$issuer,'staff_id'=>7,'filters_json'=>json_encode($filters),'delegation_hash'=>'','delivery_mode'=>$delivery,'expires_at'=>gmdate('Y-m-d H:i:s',time()+86400),'created_at'=>gmdate('Y-m-d H:i:s'),'status'=>$scenario==='sent'?'sent':'ready','summary_json'=>json_encode(['total'=>23,'issued'=>22,'received'=>1,'cancelled'=>0,'local'=>0,'national'=>23,'saved_package'=>true]),'rendered_count'=>23,'document_count'=>23,'prepared_count'=>23,'part_count'=>1,'sent_count'=>$scenario==='sent'?1:0,'retention_days'=>30,'mail_request_id'=>'','recipients_enc'=>'','error_message'=>null];
    if(in_array($scenario,['ready','sent','bad_summary','foreign','missing_parts'],true)) {
        if($scenario==='bad_summary'){$job['summary_json']='{bad';}
        if($scenario==='foreign'){$job['issuer_tax_id']=$issuer==='11222333000181'?'99888777000100':'11222333000181';}
        $db->insert($prefix.'nfse_nacional_package_jobs',$job);
        $db->insert($prefix.'nfse_nacional_package_parts',['job_id'=>$id,'part_number'=>1,'byte_size'=>1024,'document_count'=>23,'status'=>'ready','delivery_id'=>null]);
    }
    if($scenario==='missing_jobs'){$db->query('DROP TABLE `'.$prefix.'nfse_nacional_package_jobs`');}
    if($scenario==='missing_parts'){$db->query('DROP TABLE `'.$prefix.'nfse_nacional_package_parts`');}
    if($scenario==='missing_history'){$db->query('DROP TABLE `'.$prefix.'nfse_nacional_accounting_deliveries`');}
    return [$db,$model,$filters,$id];
}
$cases=0;
foreach([PDO::ERRMODE_EXCEPTION,PDO::ERRMODE_SILENT] as $mode) {
    foreach(['link','attachment'] as $delivery) {
        foreach([['','11222333000181'],['company_two_','99888777000100']] as [$prefix,$issuer]) {
            foreach(['initial','environment','ready','sent','bad_summary','foreign','missing_jobs','missing_parts','missing_history'] as $scenario) {
                ++$cases;[$db,$model,$filters,$id]=sqlFixture151($mode,$scenario,$delivery,$prefix,$issuer);
                $before=sqlSnapshot151($db);$db->observed=[];
                $r=new ReflectionClass(Nfse_nacional::class);$c=$r->newInstanceWithoutConstructor();$r->getProperty('fiscal')->setValue($c,$model);
                $query=$scenario==='initial'?[]:['environment'=>'1'];
                $c->input=new class($query) { function __construct(private $query){} function get($name){return $this->query[$name]??null;}function method(){return 'get';} };
                $c->load=new class($root) { public array $data=[];function __construct(private $root){} function view($name,$data){$this->data=$data;extract($data);require $this->root.'/views/accounting.php';} };
                $label="$mode / $delivery / $prefix / $scenario";
                ob_start();try{$c->accounting();$html=ob_get_contents();}finally{ob_end_clean();}
                sqlCheck151(str_contains($html,'Selecionar documentos')&&str_contains($html,'app.options'),'página/cabeçalho completos: '.$label);
                $warning=in_array($scenario,['bad_summary','missing_jobs','missing_history'],true);
                sqlCheck151((!empty($c->load->data['page_error']))===$warning,'aviso restrito à falha real: '.$label);
                sqlCheck151(!str_contains($html,'SQLSTATE')&&!str_contains($html,'no such table'),'sem diagnóstico SQL na tela: '.$label);
                sqlCheck151(sqlSnapshot151($db)===$before,'notas, NSU, pacotes e configurações intactos: '.$label);
                foreach($db->observed as $sql) {
                    sqlCheck151(str_starts_with($sql,'SELECT'),'abrir a página é somente leitura: '.$label);
                    if(str_contains($sql,'FROM `'.$prefix.'nfse_nacional_settings`')){
                        sqlCheck151(!str_contains($sql,'`scope`')&&!str_contains($sql,'`filters_json`')&&!str_contains($sql,'`delivery_mode`'),'settings sem filtros de pacotes: '.$label);
                    }
                    if(str_contains($sql,'FROM `'.$prefix.'options`')){
                        sqlCheck151(!str_contains($sql,'nfse_nacional_'),'consulta posterior do CRM isolada: '.$label);
                    }
                }
                if(in_array($scenario,['ready','sent','missing_parts'],true)) {
                    sqlCheck151($c->load->data['package_jobs'][0]['id']===$id&&$c->load->data['report']['total']===23,'pacote salvo é reaproveitado: '.$label);
                    // Finance uses the retained summary, without reading individual parts when opening the page.
                    sqlCheck151(!str_contains(implode("\n",$db->observed),'nfse_nacional_package_parts'),'sem leitura de partes na abertura: '.$label);
                    foreach (['zip'=>'package_download', 'pdf'=>'package_report'] as $format=>$endpoint) {
                        $url=admin_url('nfse_nacional/nfse_nacional/'.$endpoint).'?job_id='.rawurlencode($id);
                        sqlCheck151(substr_count($html,'data-package-file="'.$format.'"')===1 && str_contains($html,'href="'.$url.'"'),
                            'download único do pacote salvo: '.$format.' / '.$label);
                    }
                    sqlCheck151(!str_contains($html,'Baixar parte')&&!str_contains($html,'part_number='),'sem downloads parciais: '.$label);
                }
                if($scenario==='foreign') {sqlCheck151($c->load->data['package_jobs']===[]&&$c->load->data['report']===null,'pacote de outro emitente não é exposto: '.$label);}
            }
        }
    }
}
echo "OK: $checks verificações em $cases cenários com CI 3.1.13, SQL real, model/controller reais; cabeçalho adaptado.\n";
