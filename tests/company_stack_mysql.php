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
    $connections[] = [$pdo,$first['database']];
}
verifyStack($connections[0][1]!==$connections[1][1], 'Tenants share a database');
foreach (['finance_stack_test', $connections[1][1]] as $denied) {
    try { $connections[0][0]->exec('USE `'.$denied.'`'); throw new RuntimeException('Cross-database access allowed'); }
    catch (PDOException $e) { verifyStack((int)$e->errorInfo[1]===1044,'Unexpected DB error'); }
}
foreach (['tenant.example.test','probe.edge.example.test'] as $domain) {
    $app->db->exec('INSERT INTO pme_organization_hosts(host,organization_id,verified) VALUES(?,?,0)', [$domain,$org]);
}
$settings->save($actor,['database'=>['use_stack'=>false,'operation'=>'manual','isolation'=>'database']]);
verifyStack(!$settings->get()['database']['use_stack'] && $settings->get()['database']['password']==='', 'Manual override used managed password');
echo "Dois bancos reais, isolamento, credenciais de execução e reexecução verificados.\n";
