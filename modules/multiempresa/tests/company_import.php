<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__).'/autoload.php';
use Multiempresa\Application\{App,CompanyImport,CompanyProfile,Installation};
use Multiempresa\Infrastructure\{Files,Schema};
use Multiempresa\Perfex\Adapter;
use Multiempresa\Domain\{Failure,Id};

function checkImport($condition, $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$root = dirname(__DIR__, 3);
$state = sys_get_temp_dir().'/finance-import-'.Id::new();
Files::mkdir($state);
$app = new App(['central'=>['dsn'=>'sqlite::memory:'], 'root'=>$root, 'native_prefix'=>'crm_', 'php_binary'=>PHP_BINARY,
    'state_dir'=>$state, 'master_key'=>base64_encode(random_bytes(32)), 'native_url'=>'https://crm.example.test/']);
Schema::install($app->db,145);
$app->db->pdo->exec('CREATE TABLE crm_staff(staffid INT,email TEXT,firstname TEXT,lastname TEXT,password TEXT,active INT,admin INT,two_factor_auth_enabled INT)');
$app->db->pdo->exec("INSERT INTO crm_staff VALUES(1,'gestor@example.test','Gestor','Teste','fixture',1,1,0)");
$app->db->pdo->exec("CREATE TABLE crm_options(name TEXT,value TEXT)");
$actor = $app->auth->syncNative(1);
$org = $app->catalog->createOrganization($actor,'Organização de teste','import-test');
(new Installation($app))->configure($actor,$org);
$release = (new Adapter($app))->register($root);
$app->db->exec("UPDATE pme_gate SET state='open',release_id=? WHERE id=1", [$release]);
$imports = new CompanyImport($app);
$cnpj = '11222333000181';
foreach ([[str_repeat($cnpj."\n",51),false,'batch_limit'],[$cnpj,true,'batch_database_mode']] as [$input,$auto,$reason]) {
    try { $imports->enqueue($actor,$org,$input,$auto,false); throw new RuntimeException('Lote inválido aceito'); }
    catch (Failure $e) { checkImport($e->reason === $reason, $e->reason); }
}
$app->db->exec('INSERT INTO pme_lookup_cache(cache_key,data,expires_at) VALUES(?,?,?)',
    [hash('sha256','public-lookup-v1:cnpj:'.$cnpj.':ie'), $app->vault->seal(['legal_name'=>'Empresa de Teste','trade_name'=>'Teste',
        'cnpj'=>$cnpj,'state_registration'=>'01234','state'=>'BA','city'=>'Salvador']), time()+60]);
$job = $imports->enqueue($actor,$org,"11.222.333/0001-81\n$cnpj\ninválido",false,false);
checkImport($job['status']==='pending' && $imports->next()===$job['id'],'Fila de processamento');
$imports->run($job['id']);
$result = $imports->status($actor,$job['id']);
checkImport($result['status']==='done' && array_column($result['rows'],'status')===['draft','duplicate','failed'], json_encode($result,JSON_UNESCAPED_UNICODE));
$profile = (new CompanyProfile($app))->get($result['rows'][0]['company_id']);
checkImport($profile['cnpj']===$cnpj && $profile['state_registration']==='01234','Dados da empresa');
checkImport(!$imports->run($job['id']), 'Lote finalizado reexecutado');
$repeat = $imports->enqueue($actor,$org,$cnpj,false,false);
$imports->run($repeat['id']);
checkImport($imports->status($actor,$repeat['id'])['rows'][0]['status']==='duplicate','CNPJ já cadastrado');
checkImport(count($app->db->all('SELECT id FROM pme_companies'))===1, 'Cadastro duplicado');
$other = $app->catalog->createOrganization($actor,'Outra organização','import-other');
$app->db->exec("INSERT INTO pme_settings(name,value) VALUES('global_configuration',?)",
    [$app->vault->seal(['database'=>['operation'=>'automatic']])]);
try { $imports->enqueue($actor,$other,$cnpj,true,true); throw new RuntimeException('Provisionamento fora da organização'); }
catch (Failure $e) { checkImport($e->reason==='organization_scope', $e->reason); }
(new Installation($app))->configure($actor,$other);
$second = $imports->enqueue($actor,$other,$cnpj,true,true);
$imports->run($second['id']);
$row = $imports->status($actor,$second['id'])['rows'][0];
checkImport($row['status']==='draft' && $row['company_id']!==$result['rows'][0]['company_id'],
    'CNPJ de outra organização com endereço incompleto deve ficar em rascunho: '.json_encode($row));
checkImport(count($app->db->all('SELECT id FROM pme_companies'))===2, 'Escopo do CNPJ por organização');
echo "Cadastro em massa validado com fila, perfil, rascunho, limite e duplicatas.\n";
