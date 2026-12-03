<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__).'/autoload.php';

use Multiempresa\Application\{AcmeCertificates,App,GlobalSettings};
use Multiempresa\Domain\{Failure,Id};
use Multiempresa\Infrastructure\{Files,HttpClient,Schema};
use Multiempresa\Integration\{Acme,Cloudflare,TlsPublisher};

function check(bool $condition, string $label): void
{
    global $count;
    if (!$condition) { throw new RuntimeException($label); }
    $count++;
    echo "PASS $label\n";
}
function unb64(string $text): string { return base64_decode(strtr($text,'-_','+/'),true); }

$count = 0;
$time = time();
$path = sys_get_temp_dir().'/pme-acme-'.Id::new();
Files::mkdir($path);
$app = new App([
    'root'=>$path,'state_dir'=>$path,'native_prefix'=>'tbl',
    'central'=>['dsn'=>'sqlite::memory:'], 'master_key'=>base64_encode(random_bytes(32)),
    'native_url'=>'https://portal.example.com/','base_url'=>'https://portal.example.com/modules/multiempresa/tenant.php',
]);
Schema::install($app->db,130);
$settings = new GlobalSettings($app);
$actor = ['id'=>Id::new(),'platform_admin'=>1];
check(!$settings->get()['acme']['enabled'],'existing installs start with ACME off');

$domain = 'crm.example.com';
$target = 'challenge.dns.example.org';
$owner = str_repeat('2',32);
$foreign = str_repeat('1',32);
$rows = [$foreign=>['id'=>$foreign,'type'=>'TXT','name'=>$target,'content'=>'other-tool','comment'=>'another client']];
$mutations = [];
$lostCreate = true;
$dns = new Cloudflare($app,new HttpClient(function($method,$url,$headers,$body) use (&$rows,&$mutations,&$lostCreate,$owner) {
    if ($method==='GET') {
        return ['success'=>true,'result'=>array_values($rows)];
    }
    $mutations[] = $method;
    if ($method==='POST') {
        $rows[$owner] = ['id'=>$owner] + $body;
        if ($lostCreate) {
            $lostCreate = false;
            throw new Failure('http_timeout','Resposta DNS interrompida.');
        }
        return ['success'=>true,'result'=>$rows[$owner]];
    }
    $id = basename(parse_url($url,PHP_URL_PATH));
    unset($rows[$id]);
    return ['success'=>true,'result'=>['id'=>$id]];
}));

$connections = [];
$blocked = true;
$publisher = new TlsPublisher(function($payload) use (&$connections,&$blocked) {
    $connections[] = $payload['operation'];
    if ($payload['operation']==='publish' && $blocked) {
        return ['ok'=>false,'domain'=>$payload['domain'],'error'=>'reload'];
    }
    return ['ok'=>true,'domain'=>$payload['domain']];
});
$delegated = true;
$resolve = static function ($host,$type) use ($domain,$target,&$rows,&$delegated) {
    if ($type === DNS_CNAME) {
        return $delegated && $host==='_acme-challenge.'.$domain ? [['target'=>$target.'.']] : [];
    }
    return array_map(static fn($rec)=>['txt'=>$rec['content']],array_values(array_filter($rows,static fn($rec)=>$rec['name']===$host)));
};

$mode = 'staging';
$base = '';
$issued = false;
$challengeSubmitted = false;
$badNonce = true;
$posts = [];
$ordered = 0;
$transport = function($method,$url,$body,$accept) use ($app,$domain,&$base,&$mode,&$challengeSubmitted,&$badNonce,&$issued,&$posts,&$ordered) {
    if (!str_starts_with($url,$base.'/')) { throw new RuntimeException('Unexpected endpoint'); }
    $path = parse_url($url,PHP_URL_PATH);
    $headers = ['replay-nonce'=>'test-'.bin2hex(random_bytes(8))];
    $reply = static fn($status,$data,$more=[])=>['status'=>$status,'headers'=>$more+$headers,'body'=>is_string($data)?$data:json_encode($data,JSON_THROW_ON_ERROR)];
    if ($method==='GET' && $path==='/directory') {
        return $reply(200,['newAccount'=>$base.'/account-new','newNonce'=>$base.'/nonce','newOrder'=>$base.'/order-new']);
    }
    if ($method==='HEAD' && $path==='/nonce') {
        return $reply(204,'');
    }
    $jws = json_decode($body,true,32,JSON_THROW_ON_ERROR);
    $protected = json_decode(unb64($jws['protected']),true,32,JSON_THROW_ON_ERROR);
    if ($protected['url']!==$url || empty($protected['nonce']) || $protected['alg']!=='RS256') {
        throw new RuntimeException('JWS protected headers are invalid');
    }
    $accountKey = 'acme_account:'.substr(hash('sha256',$mode.'|admin@example.com'),0,48);
    $account = $app->vault->open($app->db->one('SELECT value FROM pme_settings WHERE name=?',[$accountKey])['value']);
    $accountPublic = openssl_pkey_get_details(openssl_pkey_get_private($account['key']))['key'];
    if (openssl_verify($jws['protected'].'.'.$jws['payload'],unb64($jws['signature']),$accountPublic,OPENSSL_ALGO_SHA256)!==1) {
        throw new RuntimeException('JWS invalid signature');
    }
    $payload = $jws['payload']==='' ? null : json_decode(unb64($jws['payload']),true,32,JSON_THROW_ON_ERROR);
    $posts[] = [$path,$payload];
    if ($path==='/account-new') {
        if (!isset($protected['jwk']) || isset($protected['kid']) || !$payload['termsOfServiceAgreed']) {
            throw new RuntimeException('Account binding invalid');
        }
        if ($badNonce) {
            $badNonce = false;
            return $reply(400,['type'=>'urn:ietf:params:acme:error:badNonce']);
        }
        return $reply(201,['status'=>'valid'],['location'=>$base.'/account']);
    }
    if (($protected['kid'] ?? '') !== $base.'/account') { throw new RuntimeException('Missing key identifier'); }
    switch ($path) {
        case '/order-new':
            if ($payload['identifiers']!==[['type'=>'dns','value'=>'*.'.$domain]]) { throw new RuntimeException('Wrong order scope'); }
            $ordered++;
            $challengeSubmitted = $issued = false;
            return $reply(201,['authorizations'=>[$base.'/authz'],'finalize'=>$base.'/finalize'],['location'=>$base.'/order']);
        case '/authz':
            if ($payload !== null) { throw new RuntimeException('Expected POST-as-GET'); }
            return $reply(200,[
                'status'=>$challengeSubmitted?'valid':'pending','wildcard'=>true,'identifier'=>['type'=>'dns','value'=>$domain],
                'challenges'=>[['type'=>'dns-01','token'=>str_repeat('t',32),'url'=>$base.'/challenge']],
            ]);
        case '/challenge':
            if (unb64($jws['payload'])!=='{}') { throw new RuntimeException('Expected empty JSON object'); }
            $challengeSubmitted = true;
            return $reply(200,['status'=>'pending'],['retry-after'=>'30']);
        case '/order':
            return $reply(200,$issued ? ['status'=>'valid','certificate'=>$base.'/cert'] : ['status'=>'ready']);
        case '/finalize':
            if (empty($payload['csr'])) { throw new RuntimeException('Missing DER CSR'); }
            $der = unb64($payload['csr']);
            $csr = "-----BEGIN CERTIFICATE REQUEST-----\n".chunk_split(base64_encode($der),64,"\n")."-----END CERTIFICATE REQUEST-----\n";
            $state = $app->vault->open($app->db->one("SELECT value FROM pme_settings WHERE name='acme_wildcard_state'")['value']);
            $config = $app->state('acme/test-certificate.cnf');
            Files::write($config,"[req]\ndistinguished_name=dn\n[dn]\n[v3]\nsubjectAltName=DNS:*.{$domain}\n");
            $cert = openssl_csr_sign($csr,null,$state['job']['private_key'],3,['config'=>$config,'x509_extensions'=>'v3','digest_alg'=>'sha256']);
            if (!$cert || !openssl_x509_export($cert,$pem)) { throw new RuntimeException('Test certificate could not be signed'); }
            $GLOBALS['test_certificate'] = $pem;
            $issued = true;
            return $reply(200,['status'=>'valid','certificate'=>$base.'/cert']);
        case '/cert':
            if ($accept!=='application/pem-certificate-chain' || $payload!==null) { throw new RuntimeException('Certificate request format invalid'); }
            return $reply(200,$GLOBALS['test_certificate']);
    }
    throw new RuntimeException('Unrecognized ACME request');
};
$job = function () use ($app,$dns,$publisher,$resolve,$transport,&$time,&$mode,&$base): AcmeCertificates {
    $base = 'https://acme-'.($mode==='staging'?'staging-':'').'v02.api.letsencrypt.org';
    return new AcmeCertificates($app,new Acme($mode,$transport),$dns,$publisher,$resolve,static function() use (&$time) { return $time; });
};
$cfg = ['enabled'=>true,'domain'=>$domain,'email'=>'admin@example.com','mode'=>$mode,'zone_id'=>str_repeat('a',32),'token'=>'dns-secret','alias'=>$target,'agreed'=>true];
$safe = $settings->save($actor,['acme'=>$cfg]);
check($safe['acme']['token_set'] && !isset($safe['acme']['token']),'administration never returns the DNS secret');
$settings->save($actor,['dns'=>['dry_run'=>true]]);
$job()->tick();
check(!$posts && !$mutations,'simulation performs no ACME or DNS writes');
$settings->save($actor,['dns'=>['dry_run'=>false]]);
$delegated = false;
$job()->tick();
check(str_contains($job()->status($cfg)['error'],'CNAME') && !$posts,'incorrect delegation is detected before contacting the CA');
$delegated = true;
for ($i=0;$i<25;$i++) {
    $time += 1000;
    $job()->tick();
    if ($job()->status($cfg)['status']==='Emissão validada em homologação') { break; }
}
check($job()->status($cfg)['status']==='Emissão validada em homologação','cron finishes a DNS-01 wildcard order');
check($connections===[],'staging never contacts the production publisher');
check($mutations===['POST','DELETE'],'ambiguous TXT creation is recovered without a second write');
check(array_keys($rows)===[$foreign],'cleanup preserves TXT belonging to another tool');
check(count(array_filter($posts,static fn($p)=>$p[0]==='/account-new'))===2,'badNonce is retried with a new nonce');

$mode = 'production';
$cfg['mode'] = $mode;
$settings->save($actor,['acme'=>['mode'=>$mode,'token'=>'']]);
check($settings->get()['acme']['token']==='dns-secret','a blank token keeps the existing credential');
for ($i=0;$i<25;$i++) {
    $time += 1000;
    $job()->tick();
    if (str_contains($job()->status($cfg)['error'],'Nginx')) { break; }
}
check($connections===['status','publish'],'production checks the publisher before ordering and calls it after cleanup');
check(str_contains($job()->status($cfg)['error'],'Nginx'),'publishing failures remain visible and retriable');
$blocked = false;
$time += 1000;
$job()->tick();
$status = $job()->status($cfg);
check($status['status']==='Certificado instalado no servidor' && $status['next_at']<$status['expires_at'],'future renewal is scheduled before expiry');
check($ordered===2 && $connections===['status','publish','publish'],'publish retry does not create another certificate');

$time = $status['next_at'] - 1;
$job()->tick();
check($ordered===2,'cron does not issue early');
$time += 10;
for ($i=0;$i<15 && !isset($rows[$owner]);$i++) { $time += 30; $job()->tick(); }
check($ordered===3 && isset($rows[$owner]),'renewal starts automatically when due');
try {
    $settings->save($actor,['acme'=>['mode'=>'staging']]);
    throw new RuntimeException('Active job allowed settings scope change');
} catch (Failure $failure) {
    check($failure->reason==='acme_in_progress','credentials cannot be redirected to another zone during a job');
}
$settings->save($actor,['acme'=>['enabled'=>false]]);
$job()->tick();
check(array_keys($rows)===[$foreign],'disabling ACME cancels the in-progress TXT without removing other records');
check((new Acme('production'))->url('https://acme-v02.api.letsencrypt.org/acme/order/1')!=='','fixed production ACME endpoint is accepted');
try {
    (new Acme('production'))->url('https://acme-staging-v02.api.letsencrypt.org/acme/order/1');
    throw new RuntimeException('Cross-environment ACME endpoint accepted');
} catch (Failure $failure) {
    check($failure->reason==='acme_endpoint','production cannot follow staging or foreign ACME URLs');
}
echo "RESULT $count ACME cron assertions passed\n";
