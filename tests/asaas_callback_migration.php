<?php
declare(strict_types=1);
// Native framework runner + real disposable MySQL. No provider or user data.
if (!getenv('ASAAS_TEST_MYSQL_DSN')) {fwrite(STDERR,"ASAAS_TEST_MYSQL_DSN required.\n");exit(2);}
define('BASEPATH',__DIR__);define('APP_MODULES_PATH',dirname(__DIR__).'/modules/');
function db_prefix(){return 'module_test_';}
function &get_instance(){return $GLOBALS['migrationCi'];}
function show_error($message){throw new RuntimeException((string)$message);}
require __DIR__.'/../application/libraries/App_module_migration.php';
class ModuleMigrationResult {
    public function __construct(private PDOStatement $s){}
    public function row(){return $this->s->fetch(PDO::FETCH_OBJ)?:null;}
    public function row_array(){return $this->s->fetch(PDO::FETCH_ASSOC)?:[];}
    public function result_array(){return $this->s->fetchAll(PDO::FETCH_ASSOC);}
}
class ModuleMigrationDb {
    private array $where=[];
    public ?string $failQuery=null;
    public function __construct(public PDO $pdo){}
    public function table_exists($t){$s=$this->pdo->prepare('SHOW TABLES LIKE ?');$s->execute([$t]);return (bool)$s->fetch();}
    public function field_exists($f,$t){$s=$this->pdo->prepare('SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');$s->execute([$t,$f]);return (bool)$s->fetch();}
    public function query($q,$args=[]){if($this->failQuery!==null&&str_contains($q,$this->failQuery))return false;$s=$this->pdo->prepare($q);$s->execute($args);return new ModuleMigrationResult($s);}
    public function where($k,$v){$this->where[$k]=$v;return $this;}
    public function select($s){return $this;}
    public function get($t){$q='SELECT * FROM `'.$t.'` WHERE '.implode(' AND ',array_map(fn($k)=>'`'.$k.'`=?',array_keys($this->where)));$args=array_values($this->where);$this->where=[];return $this->query($q,$args);}
    public function update($t,$row){$q='UPDATE `'.$t.'` SET '.implode(',',array_map(fn($k)=>'`'.$k.'`=?',array_keys($row))).' WHERE '.implode(' AND ',array_map(fn($k)=>'`'.$k.'`=?',array_keys($this->where)));$args=array_merge(array_values($row),array_values($this->where));$this->where=[];return (bool)$this->query($q,$args);}
}
$pdo=new PDO(getenv('ASAAS_TEST_MYSQL_DSN'),getenv('ASAAS_TEST_MYSQL_USER')?:'root',getenv('ASAAS_TEST_MYSQL_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db=new ModuleMigrationDb($pdo);
$module = file_get_contents(APP_MODULES_PATH . 'asaas/asaas.php');
if (!preg_match('/^ *\*? *Version:\s*(\d+\.\d+\.\d+)/mi', $module, $match)) {
    throw new RuntimeException('Versão do módulo ausente');
}
$version = $match[1];
$GLOBALS['migrationCi'] = (object) [
    'db' => $db,
    'load' => new class { function dbforge() {} },
    'lang' => new class { function load($name) {} function line($name) { return $name . ' %s'; } },
    'app_modules' => new class($version) {
        public function __construct(private string $version) {}
        public function get($name) { return ['headers' => ['version' => $this->version]]; }
    },
];
$CI = &get_instance();
function verify($condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$pdo->exec('CREATE TABLE module_test_modules(module_name VARCHAR(50) PRIMARY KEY,installed_version VARCHAR(20)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE module_test_clients(userid INT PRIMARY KEY) ENGINE=InnoDB');
$pdo->exec("INSERT INTO module_test_modules VALUES('asaas','1.5.7')");
require APP_MODULES_PATH . 'asaas/install.php';
foreach (['payments_map', 'webhook_events', 'recurring_authorizations', 'recurring_jobs', 'pix_authorizations', 'pix_jobs'] as $table) {
    verify($db->table_exists(db_prefix() . 'asaas_' . $table), 'Instalação incompleta: ' . $table);
}
$insert = "INSERT INTO module_test_asaas_webhook_events(event_id,payload,process_status) VALUES('fixture','{}','processed')";
$pdo->exec($insert);
require APP_MODULES_PATH . 'asaas/install.php';
try {
    $pdo->exec($insert);
    throw new RuntimeException('Evento duplicado aceito');
} catch (PDOException $error) {
    verify(($error->errorInfo[1] ?? 0) === 1062, 'Falha diferente de chave duplicada');
}
$pdo->exec('DROP TABLE module_test_asaas_pix_jobs');
$db->failQuery = 'CREATE TABLE `module_test_asaas_pix_jobs`';
$readVersion = static fn () => $pdo->query('SELECT installed_version FROM module_test_modules')->fetchColumn();
try { (new App_module_migration('asaas'))->to_latest(); } catch (RuntimeException $error) {}
verify($readVersion() === '1.5.7', 'Falha de banco avançou a versão instalada');
$db->failQuery = null;
(new App_module_migration('asaas'))->to_latest();
verify($db->table_exists('module_test_asaas_pix_jobs') && $readVersion() === $version, 'Reaplicação incompleta');
verify((new App_module_migration('asaas'))->to_latest() === true, 'Atualização não é idempotente');
verify($pdo->query('SELECT payload FROM module_test_asaas_webhook_events')->fetchColumn() === '{}', 'Histórico perdido na atualização');
echo "Instalação, falha, replay e atualização do módulo $version confirmados.\n";
