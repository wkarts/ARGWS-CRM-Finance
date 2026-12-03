<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__).'/autoload.php';
use Multiempresa\Application\{App,CatalogRemoval,CompanyRoutes,GlobalSettings,Organizations,Resources};
use Multiempresa\Domain\{Failure,Id};
use Multiempresa\Http\Resolver;
use Multiempresa\Infrastructure\{Files,HttpClient,Schema};
use Multiempresa\Integration\{Cloudflare,DomainReadiness};

$state = sys_get_temp_dir().'/pme-wildcard-'.Id::new();
Files::mkdir($state);
$app = new App([
    'root'=>$state,'central'=>['dsn'=>'sqlite::memory:','table_prefix'=>'core_multiempresa_'],
    'native_prefix'=>'core_','master_key'=>base64_encode(random_bytes(32)),'state_dir'=>$state,
    'native_url'=>'https://portal.example.com/','base_url'=>'https://portal.example.com/modules/multiempresa/tenant.php',
]);
Schema::install($app->db, 129);
$app->db->pdo->exec('CREATE TABLE core_options(name VARCHAR(100), value TEXT)');
$actor = ['id'=>Id::new(),'platform_admin'=>1];
$tests = 0;
function verify(bool $result, string $label): void
{
    global $tests;
    if (!$result) { throw new RuntimeException('FAIL '.$label); }
    $tests++;
    echo "PASS $label\n";
}
function denied(callable $action, string $reason): void
{
    try { $action(); } catch (Failure $failure) { verify($failure->reason === $reason, $reason); return; }
    throw new RuntimeException('Expected '.$reason);
}
function createCompany(App $app, string $org, string $slug): array
{
    $id = Id::new();
    $app->db->exec("INSERT INTO pme_companies(id,organization_id,slug,name,mode,table_prefix,storage_identity,secrets,status,created_at) VALUES(?,?,?,?,'database','',?,?,'active',?)", [
        $id,$org,$slug,$slug,$id,$app->vault->seal(['connection'=>['database'=>$slug],'encryption_key'=>$id]),time(),
    ]);
    return $app->catalog->company($id);
}

$settings = new GlobalSettings($app);
$settings->save($actor, ['dns'=>['manual_confirmed'=>true,'base_domain'=>'CRM.Example.COM.','address_mode'=>'company']]);
$global = $settings->get()['dns'];
verify($global['base_domain']==='crm.example.com' && $global['token']==='' && $global['target']==='', 'existing wildcard uses no provider credentials or target');
$success = [];
$checks = [];
$readiness = new DomainReadiness($app, new HttpClient(function ($method,$url) use ($app,&$success,&$checks) {
    parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
    $host = parse_url($url, PHP_URL_HOST);
    $checks[] = $host;
    if (!isset($success[$host])) { throw new Failure('http_dns', 'Pending DNS'); }
    return ['proof'=>$app->vault->mac('domain-ready:'.$host.':'.$query['challenge'])];
}));
$provider = new Cloudflare($app, new HttpClient(fn()=>throw new RuntimeException('External mode must not contact Cloudflare')));
$organizations = new Organizations($app, $readiness, $provider);
$main = $organizations->save($actor, ['name'=>'Grupo Novo','slug'=>'grupo']);
$other = $organizations->save($actor, ['name'=>'Outro Grupo','slug'=>'outro','external_base_domain'=>'clientes.example.net']);
$a = createCompany($app, $main['id'], 'alfa');
$b = createCompany($app, $main['id'], 'beta');
$c = createCompany($app, $other['id'], 'alfa');
$organizations->save($actor, ['id'=>$other['id'],'company_domains'=>[$c['id']=>'contabilidade.example.org']]);
denied(fn()=>$organizations->save($actor, ['id'=>$other['id'],'company_domains'=>[$a['id']=>'fora.example.net']]), 'organization_scope');
denied(fn()=>$organizations->save(['id'=>Id::new(),'platform_admin'=>0], ['id'=>$other['id'],'external_base_domain'=>'blocked.example.net']), 'platform_admin');

$resolver = new Resolver($app);
$old = 'anterior-grupo.crm.example.com';
$app->db->exec('INSERT INTO pme_hosts(host,company_id,verified) VALUES(?,?,1)', [$old,$a['id']]);
$success['beta-grupo.crm.example.com'] = true;
$applied = $organizations->provisionDns($actor, $main['id'], null, null, null, true);
verify($applied['https_pending'] && $app->catalog->url($a)==='https://'.$old.'/', 'old company URL remains available while replacement is pending');
denied(fn()=>$resolver->resolve('alfa-grupo.crm.example.com','/admin'), 'unknown_host');
denied(fn()=>$resolver->resolve('inexistente.crm.example.com','/'), 'unknown_host');

$readiness->refreshPending(1);
$ctx = $resolver->resolve('Beta-Grupo.crm.example.com:443','/admin');
verify($ctx->companyId===$b['id'] && $ctx->route==='admin' && $ctx->connection['database']==='beta', 'wildcard requests resolve to the exact verified company and its connection');
denied(fn()=>$resolver->resolve('beta-grupo.crm.example.com','/o/grupo/e/alfa/admin'), 'context_mismatch');

$success['alfa-grupo.crm.example.com'] = true;
$success['grupo.crm.example.com'] = true;
$readiness->refreshPending(3);
verify($app->catalog->url($a)==='https://alfa-grupo.crm.example.com/', 'valid HTTPS makes the new company host canonical');
denied(fn()=>$resolver->resolve($old,'/admin'), 'unknown_host');
$success['outro.clientes.example.net'] = true;
$success['contabilidade.example.org'] = true;
$organizations->provisionDns($actor, $other['id'], null, null, null, true);
verify($app->catalog->url($c)==='https://contabilidade.example.org/', 'company can use its exact domain alongside wildcard companies');
verify($resolver->resolve('contabilidade.example.org','/authentication/login')->companyId===$c['id'], 'client route uses the company owning the exact hostname');
$foreignKey = (new CompanyRoutes($app))->key($a['id']);
denied(fn()=>$resolver->resolve('outro.clientes.example.net','/'.$foreignKey.'/admin'), 'organization_scope');

$organizations->save($actor, ['id'=>$other['id'],'company_domains'=>[$c['id']=>'beta-grupo.crm.example.com']]);
denied(fn()=>$organizations->provisionDns($actor,$other['id'],null,null,null,true), 'dns_collision');
verify($app->catalog->url($c)==='https://contabilidade.example.org/', 'duplicate hostname leaves the prior scope and route intact');
$organizations->save($actor, ['id'=>$other['id'],'company_domains'=>[$c['id']=>'portal.example.com']]);
denied(fn()=>$organizations->provisionDns($actor,$other['id'],null,null,null,true), 'dns_collision');
$replayed = new DomainReadiness($app, new HttpClient(fn()=>['proof'=>$readiness->proof('contabilidade.example.org')]));
verify(!$replayed->ready('contabilidade.example.org'), 'stale proof cannot approve a new HTTPS check');
$wrong = new DomainReadiness($app, new HttpClient(function($method,$url) use($readiness) {
    parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
    return ['proof'=>$readiness->proof('outra.example.org', $query['challenge'])];
}));
verify(!$wrong->ready('contabilidade.example.org'), 'proof from another host cannot approve the company address');

$managed = array_replace($global, [
    'enabled'=>true,'token'=>'fixture-token','zone_id'=>str_repeat('a',32),
    'type'=>'CNAME','target'=>'portal.example.com','managed_wildcard_dns'=>true,
]);
$providerMethods = [];
$externalTarget = 'PORTAL.EXAMPLE.COM.';
$externalWildcard = new Cloudflare($app, new HttpClient(function($method,$url) use (&$providerMethods,&$externalTarget) {
    $providerMethods[] = $method;
    return ['success'=>true,'result'=>[['name'=>'*.crm.example.com','type'=>'CNAME','content'=>$externalTarget,'proxied'=>false,'id'=>str_repeat('b',32)]]];
}));
$r = $externalWildcard->ensure($managed,$main['id'],null,'grupo.crm.example.com',$managed['target']);
verify($r['external'] && $providerMethods===['GET'], 'matching existing wildcard is reused through read-only provider access');
verify(!(new Resources($app))->list(Cloudflare::SHARED), 'external wildcard is absent from deletion inventory');
$providerMethods = [];
(new Organizations($app, $readiness, $externalWildcard))->provisionDns($actor,$main['id'],null,null,$managed,true);
verify($providerMethods===['GET'], 'bulk application checks one wildcard for the organization and all of its companies');
$externalTarget = 'outra-origem.example.com';
denied(fn()=>$externalWildcard->ensure($managed,$main['id'],null,'grupo.crm.example.com',$managed['target']), 'dns_owned_elsewhere');
verify($providerMethods===['GET','GET'], 'incompatible external wildcard is never changed');

$settings->save($actor,['dns'=>['dry_run'=>true]]);
$before = $app->db->all('SELECT * FROM pme_hosts');
verify($organizations->provisionDns($actor,$main['id'],null,null,null,true)['simulated'] && $before===$app->db->all('SELECT * FROM pme_hosts'), 'simulation leaves routes untouched with external DNS');
$settings->save($actor,['dns'=>['dry_run'=>false]]);
$app->db->exec("UPDATE pme_organization_config SET status='manual' WHERE organization_id=?", [$main['id']]);
unset($success['alfa-grupo.crm.example.com']);
$organizations->provisionDns($actor, $main['id'], null, null, null, true);
$readiness->refreshPending();
denied(fn()=>$resolver->resolve('alfa-grupo.crm.example.com','/admin'), 'unknown_host');
verify($app->catalog->url($a)!=='https://alfa-grupo.crm.example.com/', 'reapplying legacy manual DNS checks previous assumed HTTPS approval');

(new CatalogRemoval($app))->company($c['id']);
$detached = $organizations->detail($actor,$other['id'])['configuration'];
verify(!isset($detached['pending_company_hosts'][$c['id']],$detached['company_domains'][$c['id']]), 'company removal clears scoped domain settings');
denied(fn()=>$resolver->resolve('contabilidade.example.org','/'), 'unknown_host');
echo "RESULT $tests wildcard routing assertions passed\n";
