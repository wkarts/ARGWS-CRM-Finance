<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('ARGWS_DB_NAME') !== 'finance_stack_test') { exit(1); }
require '/app/modules/multiempresa/autoload.php';

use Multiempresa\Application\{App,DatabaseProvisioning,DockerDatabase,GlobalSettings,Onboarding};
use Multiempresa\Domain\Id;
use Multiempresa\Infrastructure\{Files,Schema};
use Multiempresa\Perfex\Installer;

function verifyStack(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
$config = ['central'=>['dsn'=>'mysql:host=database;dbname=finance_stack_test;charset=utf8mb4',
    'username'=>getenv('ARGWS_DB_USER'),'password'=>getenv('ARGWS_DB_PASSWORD'),'table_prefix'=>'crm_multiempresa_'],
    'root'=>'/app','state_dir'=>dirname(Installer::configPath()),'native_prefix'=>'crm_',
    'base_url'=>'https://crm.example.test/modules/multiempresa/tenant.php', 'require_https'=>true,
    'master_key'=>base64_encode(random_bytes(32)),'native_url'=>'https://crm.example.test/'];
$app = new App($config);
Files::write(Installer::configPath(), '<?php return '.var_export($config,true).';');
Schema::install($app->db,147);
$app->db->pdo->exec('CREATE TABLE crm_modules(module_name VARCHAR(50), active INT)');
$app->db->pdo->exec("INSERT INTO crm_modules VALUES('multiempresa',1)");
// The same PHP process stays alive between maintenance cycles in the web container.
require_once '/opt/argws-crm-provisioner/company-maintenance.php';
$app->db->pdo->exec("UPDATE crm_modules SET active=0 WHERE module_name='multiempresa'");
$countConnections = static fn() => (int)$app->db->pdo->query(
    "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE USER=SUBSTRING_INDEX(CURRENT_USER(),'@',1) AND DB=DATABASE()"
)->fetchColumn();
$totalConnections = static fn() => (int)$app->db->pdo->query("SHOW GLOBAL STATUS LIKE 'Connections'")->fetchColumn(1);
$baseline = $countConnections();
$before = $totalConnections();
for ($cycle = 0; $cycle < 170; ++$cycle) {
    runCompanyMaintenanceCycle();
}
// MySQL can briefly list a closing connection while processing its disconnect.
for ($attempt = 0; $attempt < 20 && $countConnections() > $baseline; ++$attempt) {
    usleep(50000);
}
verifyStack($totalConnections() - $before >= 170, 'Maintenance did not reach MySQL in each cycle');
verifyStack($countConnections() <= $baseline, 'Idle maintenance connections accumulated in MySQL');
$app->db->pdo->exec("UPDATE crm_modules SET active=1 WHERE module_name='multiempresa'");
echo "170 ciclos de manutenção concluídos sem acumular conexões MySQL.\n";
$legacy = GlobalSettings::defaults()['database'];
$legacy['operation'] = 'automatic';
$legacy['use_stack'] = false;
$app->db->exec('INSERT INTO pme_settings(name,value) VALUES(?,?)',['global_configuration',$app->vault->seal(['database'=>$legacy])]);
verifyStack(!DockerDatabase::inherit(['isolation'=>'prefix']) && !DockerDatabase::inherit(['host'=>'outro.example.test']), 'Custom database replaced');
$settings = new GlobalSettings($app);
$db = $settings->get()['database'];
verifyStack($db['use_stack'] && $db['operation']==='automatic' && $db['isolation']==='database','Stack database was not selected');
verifyStack(!isset($settings->get(true)['database']['password']) && !getenv('MYSQL_ROOT_PASSWORD'), 'Administrative secret exposed');
$actor = ['platform_admin'=>true,'id'=>null];
$settings->save($actor,['database'=>['use_stack'=>true]]);
$row = $app->db->one("SELECT value FROM pme_settings WHERE name='global_configuration'");
verifyStack($app->vault->open($row['value'])['database']===['use_stack'=>true], 'Managed secret was copied');
$org = $app->catalog->createOrganization($actor,'Stack','stack');
$app->db->exec("UPDATE pme_gate SET state='active' WHERE id=1");
$probe = (new Onboarding($app))->check($actor, ['organization_id'=>$org,'slug'=>'empresa-teste']);
verifyStack($probe['connected'] && $probe['database_operation']==='automatic', 'Wizard connection test did not use the stack account');
$service = new DatabaseProvisioning($app);
$connections = [];
foreach (['alpha','beta'] as $slug) {
    $id = Id::new();
    $payload = ['mode'=>'database','db_operation'=>'automatic','global_snapshot'=>['database'=>$db],
        'organization_id'=>$org,'slug'=>$slug,'prefix'=>'crm_'];
    $first = $service->prepare($payload,$id)['runtime_connection'];
    $again = $service->prepare($payload,$id)['runtime_connection'];
    verifyStack($first===$again && $first['username']!==$db['username'], 'Retry changed tenant ownership');
    $pdo = $app->storage('database')->connect($first);
    $service->validateApplicationPermissions($pdo,'database',$first['database'],'crm_');
    $pdo->exec('CREATE TABLE own_table(id INT)');
    $app->db->exec('INSERT INTO pme_companies(id,organization_id,slug,name,mode,table_prefix,storage_identity,secrets,status,schema_version,created_at)
        VALUES(?,?,?,?,?,?,?,?,?,?,?)', [$id,$org,$slug,$slug,'database','crm_',hash('sha256',$id),
        $app->vault->seal(['connection'=>$first]),'active',147,time()]);
    $connections[] = [$pdo,$first['database']];
}
verifyStack($connections[0][1]!==$connections[1][1], 'Tenants share a database');
foreach (['finance_stack_test', $connections[1][1]] as $denied) {
    try { $connections[0][0]->exec('USE `'.$denied.'`'); throw new RuntimeException('Cross-database access allowed'); }
    catch (PDOException $e) { verifyStack((int)$e->errorInfo[1]===1044,'Unexpected DB error'); }
}
// Load the shipped phpMyAdmin configuration with the two registered tenant connections.
$primaryConfig = "<?php\n";
foreach (['HOSTNAME'=>'HOST', 'USERNAME'=>'USER', 'PASSWORD'=>'PASSWORD', 'NAME'=>'NAME'] as $constant=>$env) {
    $primaryConfig .= "define('APP_DB_".$constant."',".var_export(getenv('ARGWS_DB_'.$env),true).");\n";
}
Files::write('/var/lib/argws-crm/config/app-config.php', $primaryConfig);
$cfg = [];
require '/opt/argws-tools/phpmyadmin/config.inc.php';
verifyStack($cfg['ServerDefault'] === 1 && count($cfg['Servers']) === 3, 'Company database selector incomplete');
foreach ($cfg['Servers'] as $index=>$serverConfig) {
    verifyStack($serverConfig['auth_type'] === 'config', 'Unexpected second database login');
    $sql = new PDO('mysql:host='.$serverConfig['host'].';port='.$serverConfig['port'], $serverConfig['user'], $serverConfig['password']);
    $dbName = stripcslashes($serverConfig['only_db'][0]);
    if ($index === 1) {
        verifyStack($dbName === 'finance_stack_test', 'Primary database is not first');
    } else {
        verifyStack(in_array($dbName, array_column($connections,1),true), 'Unexpected company database');
        $sql->query('SELECT id FROM `'.$dbName.'`.own_table');
    }
}
foreach (['tenant.example.test','probe.edge.example.test'] as $domain) {
    $app->db->exec('INSERT INTO pme_organization_hosts(host,organization_id,verified) VALUES(?,?,0)', [$domain,$org]);
}
$settings->save($actor,['database'=>['use_stack'=>false,'operation'=>'manual','isolation'=>'database']]);
verifyStack(!$settings->get()['database']['use_stack'] && $settings->get()['database']['password']==='', 'Manual override used managed password');
echo "Dois bancos reais, isolamento, credenciais de execução e reexecução verificados.\n";
