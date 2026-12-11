<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/autoload.php';

use Multiempresa\Application\{App, BrlCurrency, CompanyBulk, Installation, StaffAccess};
use Multiempresa\Domain\{Failure, Id};
use Multiempresa\Infrastructure\{AdvisoryLock, Schema};

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS $message\n";
}

function createNative(PDO $pdo, string $prefix): void
{
    $pdo->exec('CREATE TABLE `'.$prefix.'options` (name VARCHAR(60),value TEXT)');
    $pdo->exec('CREATE TABLE `'.$prefix.'staff` (
        staffid INT AUTO_INCREMENT PRIMARY KEY, firstname VARCHAR(100), lastname VARCHAR(100), email VARCHAR(190),
        password VARCHAR(255), datecreated DATETIME, admin TINYINT DEFAULT 0, active TINYINT DEFAULT 1,
        is_not_staff TINYINT DEFAULT 0, role INT DEFAULT 0, two_factor_auth_enabled TINYINT DEFAULT 0
    )');
    $pdo->exec('CREATE TABLE `'.$prefix.'roles` (roleid INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190), permissions TEXT)');
    $pdo->exec('CREATE TABLE `'.$prefix.'staff_permissions` (
        staff_id INT, feature VARCHAR(60), capability VARCHAR(60), UNIQUE(staff_id,feature,capability)
    )');
    $pdo->exec('CREATE TABLE `'.$prefix.'currencies` (
        id INT AUTO_INCREMENT PRIMARY KEY, symbol VARCHAR(10), name VARCHAR(20), decimal_separator VARCHAR(5),
        thousand_separator VARCHAR(5), placement VARCHAR(10), isdefault TINYINT
    )');
    $pdo->exec('CREATE TABLE `'.$prefix.'invoices` (id INT PRIMARY KEY, currency INT, total DECIMAL(15,2))');
}

function makeCompany(App $app, array $connection, string $org, string $slug, string $prefix): array
{
    $id = Id::new();
    $mode = $prefix === '' ? 'database' : 'prefix';
    $pdo = $app->storage($mode)->connect($connection);
    createNative($pdo, $prefix);
    $pdo->exec('CREATE TABLE `'.$prefix.'pme_owner` (id INT PRIMARY KEY,company_id VARCHAR(32))');
    $q = $pdo->prepare('INSERT INTO `'.$prefix.'pme_owner` VALUES(1,?)');
    $q->execute([$id]);
    $app->db->exec("INSERT INTO pme_companies
        (id,organization_id,slug,name,mode,table_prefix,storage_identity,secrets,status,schema_version,created_at)
        VALUES(?,?,?,?,?,?,?,?,'active',341,?)",
        [$id,$org,$slug,ucfirst($slug),$mode,$prefix,hash('sha256',$connection['database']),$app->vault->seal(['connection'=>$connection]),time()]);
    return [$id,$pdo];
}

function addStaff(PDO $pdo, string $prefix, string $email, bool $admin): int
{
    $q = $pdo->prepare('INSERT INTO `'.$prefix.'staff` (email,firstname,lastname,password,datecreated,admin) VALUES (?,?,?,?,NOW(),?)');
    $q->execute([$email,substr($email,0,strpos($email,'@')),'Teste','fixture-hash',(int)$admin]);
    return (int)$pdo->lastInsertId();
}

function plan(CompanyBulk $bulk, array $actor, string $operation, array $companies, array $staff = [], int $role = 0, bool $all = false): array
{
    $queued = $bulk->preview($actor, [
        'operation'=>$operation, 'company_ids'=>implode(',',$companies),'staff_ids'=>implode(',',$staff),
        'role_id'=>$role, 'all_companies'=>$all ? '1' : '0',
    ]);
    $bulk->run($queued['id']);
    return $bulk->status($actor,$queued['id']);
}

function applyPlan(CompanyBulk $bulk, array $actor, array $plan): array
{
    $bulk->confirm($actor,$plan['id'],false);
    $bulk->run($plan['id']);
    return $bulk->status($actor,$plan['id']);
}

function legacyCurrency(PDO $pdo, string $prefix): void
{
    $q = $pdo->prepare('INSERT INTO `'.$prefix.'currencies` VALUES (1,?,?,?,?,?,1),(2,?,?,?,?,?,0)');
    $q->execute(['$','USD','.',',','before','€','EUR',',','.','before']);
}

$port = (int)getenv('PME_BULK_TEST_PORT');
if ($port < 1) {
    throw new RuntimeException('Configure PME_BULK_TEST_PORT para um MariaDB de teste local.');
}
$server = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$base = 'bulk_'.bin2hex(random_bytes(6));
$databases = [$base.'_main',$base.'_tenant',$base.'_shared'];
try {
    foreach ($databases as $database) {
        $server->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }
    $app = new App([
        'central'=>['dsn'=>"mysql:host=127.0.0.1;port=$port;dbname=$databases[0];charset=utf8mb4",'username'=>'root','password'=>''],
        'master_key'=>base64_encode(random_bytes(32)), 'native_prefix'=>'tbl',
        'state_dir'=>sys_get_temp_dir().'/'.$base,
    ]);
    Schema::install($app->db,153);
    $app->db->exec("INSERT INTO pme_jobs(id,type,target,actor_id,status,created_at,result) VALUES('fixture','backup','fixture','fixture','done',1,'{\"backup\":\"preserved\"}')");
    Schema::install($app->db,154);
    Schema::install($app->db,154);
    check($app->db->one("SHOW COLUMNS FROM pme_jobs WHERE Field='result'")['Type']==='longtext'
        && $app->db->one("SELECT result FROM pme_jobs WHERE id='fixture'")['result']==='{"backup":"preserved"}', 'migration widens jobs without losing existing entries');

    $main = $app->db->pdo;
    createNative($main,'tbl');
    $admin = addStaff($main,'tbl','admin@example.test',true);
    $bruna = addStaff($main,'tbl','bruna@example.test',false);
    $caio = addStaff($main,'tbl','caio@example.test',false);
    $external = addStaff($main,'tbl','external@example.test',false);
    $actor = $app->auth->syncNative($admin);
    $org = $app->catalog->createOrganization($actor,'Grupo 1','grupo-1');
    $outside = $app->catalog->createOrganization($actor,'Grupo 2','grupo-2');
    $app->db->exec("INSERT INTO pme_settings(name,value) VALUES('installation_organization',?)", [$app->vault->seal(['organization_id'=>$org])]);

    $connection = ['host'=>'127.0.0.1','port'=>$port,'username'=>'root','password'=>''];
    [$first,$tenant] = makeCompany($app,$connection+['database'=>$databases[1]],$org,'first','');
    [$second,$shared] = makeCompany($app,$connection+['database'=>$databases[2]],$org,'second','emp_');
    [$third] = makeCompany($app,$connection+['database'=>$databases[2]],$outside,'outside','other_');
    $outsideUser = $app->auth->syncNative($external);
    (new StaffAccess($app))->savePreference($outsideUser['id'], ['identity_company'=>$third,'principal_access'=>0]);
    $bulk = new CompanyBulk($app);

    try {
        $bulk->choices($outsideUser,'targets','');
        throw new RuntimeException('non-admin request accepted');
    } catch (Failure $failure) {
        check($failure->reason==='platform_admin','requires native global administrator');
    }
    check(count($bulk->choices($actor,'staff','bruna teste'))===1,'search by complete name');
    check(count($bulk->choices($actor,'staff','%'))===0,'search escapes SQL wildcards');

    $plan = plan($bulk,$actor,'promote',[Installation::ID],[$bruna,$caio],0,true);
    $rows = array_column($plan['targets'],null,'id');
    check(count($rows)===4 && $rows[$third]['status']==='review' && $rows[$first]['eligible_names']===['bruna Teste','caio Teste'],
        'preview includes principal explicitly and excludes cross-organization staff');
    check((int)$tenant->query('SELECT COUNT(*) FROM staff')->fetchColumn()===0,'preview does not write local accounts');
    $result = applyPlan($bulk,$actor,$plan);
    check($result['status']==='done' && (int)$tenant->query('SELECT COUNT(*) FROM staff WHERE admin=1')->fetchColumn()===2
        && (int)$shared->query('SELECT COUNT(*) FROM emp_staff WHERE admin=1')->fetchColumn()===2
        && (int)$shared->query('SELECT COUNT(*) FROM other_staff')->fetchColumn()===0,'promotes staff across exclusive and shared storage safely');
    $centralBruna = $app->auth->syncNative($bruna);
    check((int)$centralBruna['platform_admin']===1 && $app->catalog->canEnter($centralBruna['id'],$first),'principal admin and tenant access are synchronized');

    $main->exec('CREATE TABLE tblstaff_database_access (staff_id INT PRIMARY KEY)');
    $main->prepare('INSERT INTO tblstaff_database_access VALUES (?)')->execute([$bruna]);
    $installer = plan($bulk,$centralBruna,'demote',[Installation::ID],[$admin]);
    check($installer['targets'][0]['status']==='review','protects the primary installer');
    $revocation = plan($bulk,$actor,'demote',[$first,Installation::ID],[$bruna,$caio]);
    check(array_column($revocation['targets'],null,'id')[$first]['status']==='review','protects last active tenant administrator');
    applyPlan($bulk,$actor,plan($bulk,$actor,'demote',[$first,Installation::ID],[$bruna]));
    check((int)$app->auth->syncNative($bruna)['platform_admin']===0 && $app->catalog->canEnter($centralBruna['id'],$first)
        && (int)$tenant->query("SELECT admin FROM staff WHERE email='bruna@example.test'")->fetchColumn()===0,'revocation keeps existing memberships');

    check((int)$main->query('SELECT COUNT(*) FROM tblstaff_database_access')->fetchColumn()===0,'revoking administration also revokes the explicit database grant');
    $q = $main->prepare('INSERT INTO tblroles(name,permissions) VALUES(?,?)');
    $q->execute(['Financeiro',serialize(['invoices'=>['view','create']])]);
    $role = (int)$main->lastInsertId();
    $shared->exec("INSERT INTO emp_roles(roleid,name,permissions) VALUES(20,'Financeiro','{}')");
    $copy = plan($bulk,$actor,'role',[$first,$second,$third],[$bruna],$role);
    $rows = array_column($copy['targets'],null,'id');
    check($rows[$second]['status']==='review' && $rows[$third]['eligible_names']===[],'role conflicts and personnel scope appear in preview');
    applyPlan($bulk,$actor,$copy);
    check((int)$tenant->query("SELECT COUNT(*) FROM staff_permissions p JOIN staff s ON s.staffid=p.staff_id JOIN roles r ON r.roleid=s.role
        WHERE s.email='bruna@example.test' AND r.name='Financeiro' AND p.feature='invoices'")->fetchColumn()===2
        && (int)$shared->query("SELECT COUNT(*) FROM other_roles WHERE name='Financeiro'")->fetchColumn()===1
        && $shared->query("SELECT permissions FROM emp_roles WHERE roleid=20")->fetchColumn()==='{}','copies role and materializes local capabilities without overwriting conflicts');

    legacyCurrency($main,'tbl');
    legacyCurrency($tenant,'');
    legacyCurrency($shared,'emp_');
    legacyCurrency($shared,'other_');
    $tenant->exec('INSERT INTO invoices VALUES(1,1,83.57)');
    $shared->exec('INSERT INTO emp_invoices VALUES(1,2,90.20)');
    $currency = plan($bulk,$actor,'currency',[Installation::ID,$first,$second,$third]);
    check(array_column($currency['targets'],null,'id')[$first]['status']==='review','foreign default used by historical invoice requires review');
    $bulk->confirm($actor,$currency['id'],false);
    $hold = new AdvisoryLock($app,'company:'.$second);
    $bulk->run($currency['id']);
    $state = $bulk->status($actor,$currency['id']);
    check($state['status']==='failed' && array_column($state['targets'],null,'id')[$second]['status']==='failed','busy target is isolated from successful targets');
    $hold->close();
    $bulk->confirm($actor,$currency['id'],true);
    $bulk->run($currency['id']);
    check($bulk->status($actor,$currency['id'])['status']==='done','retries only failed companies');
    $standard = $main->query('SELECT * FROM tblcurrencies')->fetch();
    check($standard['name']==='BRL' && $standard['symbol']==='R$' && $standard['decimal_separator']===','
        && $standard['thousand_separator']==='.' && (int)$main->query('SELECT COUNT(*) FROM tblcurrencies')->fetchColumn()===1,
        'standardizes principal and removes unused seeded currencies');
    check($shared->query('SELECT name FROM emp_currencies WHERE id=2')->fetchColumn()==='EUR'
        && $tenant->query('SELECT name FROM currencies WHERE id=1')->fetchColumn()==='USD'
        && $shared->query('SELECT total FROM emp_invoices WHERE id=1')->fetchColumn()==='90.20'
        && $tenant->query('SELECT total FROM invoices WHERE id=1')->fetchColumn()==='83.57','keeps referenced currency IDs and monetary values');
    $shared->exec("UPDATE other_currencies SET name='USD' WHERE isdefault=1");
    $changed = plan($bulk,$actor,'currency',[$third]);
    $shared->exec("UPDATE other_currencies SET name='CAD' WHERE isdefault=1");
    $state = applyPlan($bulk,$actor,$changed);
    check($state['status']==='failed' && $shared->query('SELECT name FROM other_currencies WHERE isdefault=1')->fetchColumn()==='CAD',
        'requires preview again when the approved currency catalog changes');
    $seed = json_decode(file_get_contents(dirname(__DIR__).'/resources/core-defaults.json'),true,32,JSON_THROW_ON_ERROR);
    $defaults = array_values(array_filter($seed,static fn($value) => is_array($value) && isset($value['currencies'])))[0];
    check($defaults['currencies']===[BrlCurrency::seed()], 'bootstrap seeds only BRL with the native formatting');
    check((int)$app->db->one("SELECT COUNT(*) AS count FROM pme_audit WHERE action='company_bulk.applied'")['count']>0, 'records applied operations in the audit log');
} finally {
    foreach ($databases as $database) {
        $server->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    }
}
