<?php
declare(strict_types=1);
namespace NfseNacional {
    // CLI cURL boundary double: this test cannot contact the national API.
    function curl_init() { return (object) ['options'=>[], 'reply'=>[], 'closed'=>false]; }
    function curl_setopt_array($h, $options) { $h->options=$options; return true; }
    function curl_exec($h) {
        $r=array_shift($GLOBALS['transport152Replies']);
        if (!is_array($r)) { throw new \LogicException('Missing synthetic response'); }
        $h->reply=$r; $GLOBALS['transport152Handles'][]=$h;
        $GLOBALS['transport152Time']+=(int)(($r['seconds']??0.01)*1000000000);
        foreach ($r['headers']??[] as $line) { ($h->options[CURLOPT_HEADERFUNCTION])($h,$line."\r\n"); }
        if (isset($r['body']) && ($h->options[CURLOPT_WRITEFUNCTION])($h,$r['body'])!==strlen($r['body'])) { $h->reply['errno']=23; return false; }
        return empty($r['errno']);
    }
    function curl_errno($h) { return $h->reply['errno']??0; }
    function curl_getinfo($h,$key) { return $key===CURLINFO_HTTP_CODE ? ($h->reply['status']??0) : 0.01; }
    function curl_close($h) { $h->closed=true; }
    function hrtime($asNumber=false) { return $GLOBALS['transport152Time']??1000000000; }
    function usleep($microseconds) { $GLOBALS['transport152Time']+=$microseconds*1000; }
}
namespace {
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
ob_start(); try { require __DIR__.'/national_service_test.php'; } finally { ob_end_clean(); }
use NfseNacional\{DistributionClient,ApiException,NationalService,NationalRepository,SyncQueue,SyncRecovery,OperationalLog};
$checks=0;
function response152(array $notes,string $env='1'): array {
    $items=[];foreach($notes as $note){$items[]=['NSU'=>$note['nsu'],'TipoDocumento'=>'NFSE','ChaveAcesso'=>$note['access_key'],'ArquivoXml'=>base64_encode(gzencode($note['xml']))];}
    return ['status'=>200,'body'=>json_encode(['TipoAmbiente'=>$env==='1'?'PRODUCAO':'HOMOLOGACAO','StatusProcessamento'=>$notes?'DOCUMENTOS_LOCALIZADOS':'NENHUM_DOCUMENTO_LOCALIZADO','Erros'=>[],'Alertas'=>[],'LoteDFe'=>$items])];
}
function reset152(array $responses): void { $GLOBALS['transport152Replies']=$responses;$GLOBALS['transport152Handles']=[];$GLOBALS['transport152Time']=1000000000; }
function failure152(callable $action): ApiException {try{$action();}catch(ApiException $e){return $e;}throw new RuntimeException('Expected a controlled failure');}
$base=new NationalFixtureModel(new NationalFixtureDatabase(),$nationalTaxId,nationalPfx($nationalTaxId));
$certificate=(new NfseNacional\CertificateResolver($base))->resolve($nationalTaxId,'1');$logs=[];
foreach(['1','2'] as $env){
    $note=nationalNote(41,$nationalTaxId,'11144477735',$env);$good=response152([$note],$env);
    $client=new DistributionClient($env,$certificate,null,function($entry)use(&$logs){$logs[]=OperationalLog::sanitize($entry);});
    foreach([6,7,16,18,28,52,55,56,92] as $errno){
        $logs=[];reset152([['errno'=>$errno,'seconds'=>4.65,'body'=>'incomplete-private-response'], $good]);
        $result=$client->distribute('40',$nationalTaxId);$handles=$GLOBALS['transport152Handles'];
        nationalCheck(count($handles)===2&&$result['next_nsu']==='41'&&$result['items'][0]['xml']===$note['xml'],'only the complete validated XML is returned after reconnect');
        nationalCheck($handles[0]!==$handles[1]&&$handles[0]->closed&&$handles[1]->closed,'independent connections are closed');
        nationalCheck($handles[0]->options[CURLOPT_URL]===$handles[1]->options[CURLOPT_URL]&&str_contains($handles[1]->options[CURLOPT_URL],'/DFe/40?'),'same issuer, environment and confirmed NSU');
        foreach($handles as $h){nationalCheck($h->options[CURLOPT_CUSTOMREQUEST]==='GET'&&$h->options[CURLOPT_SSL_VERIFYPEER]===true&&$h->options[CURLOPT_SSL_VERIFYHOST]===2&&$h->options[CURLOPT_FOLLOWLOCATION]===false,'GET, TLS/host validation and no redirects');}
        nationalCheck($handles[1]->options[CURLOPT_HTTP_VERSION]===CURL_HTTP_VERSION_1_1&&$handles[1]->options[CURLOPT_FRESH_CONNECT]===true&&$handles[1]->options[CURLOPT_FORBID_REUSE]===true,'fresh compatible HTTP/1.1 connection');
        if(defined('CURLOPT_SSLCERT_BLOB')){nationalCheck($handles[0]->options[CURLOPT_SSLCERT_BLOB]===$handles[1]->options[CURLOPT_SSLCERT_BLOB],'same mTLS certificate');}
        nationalCheck($handles[1]->options[CURLOPT_TIMEOUT]<=15&&$handles[1]->options[CURLOPT_CONNECTTIMEOUT]<=10,'bounded reconnection timeout');
        nationalCheck(count($logs)===1&&$logs[0]['transport_attempts']===2&&$logs[0]['transport_first_errno']===$errno&&$logs[0]['operation_status']==='success','recovered request records numeric diagnostics');
        nationalCheck(!str_contains(json_encode($logs),$nationalTaxId)&&!str_contains(json_encode($logs),'incomplete-private-response')&&!str_contains(json_encode($logs),'BEGIN CERTIFICATE'),'sanitized diagnostics');
    }
    foreach([23,35,51,58,60,77,86,1] as $errno){reset152([['errno'=>$errno]]);failure152(fn()=>$client->distribute('40',$nationalTaxId));nationalCheck(count($GLOBALS['transport152Handles'])===1,'no immediate retry for TLS, credentials, limits or unknown failure '.$errno);}
    foreach([401,403,429,503] as $status){reset152([['errno'=>56,'status'=>$status,'headers'=>['Retry-After: 7200']]]);$e=failure152(fn()=>$client->distribute('40',$nationalTaxId));nationalCheck(count($GLOBALS['transport152Handles'])===1&&$e->httpStatus()===$status&&$e->retryAfter()===7200,'partial HTTP response preserves status and cooldown');}
    reset152([['errno'=>56,'status'=>200,'headers'=>['Retry-After: 120']]]);$e=failure152(fn()=>$client->distribute('40',$nationalTaxId));nationalCheck(count($GLOBALS['transport152Handles'])===1&&SyncRecovery::classify($e,1)['delay']===120,'partial 200 respects Retry-After');
    reset152([['errno'=>28,'seconds'=>40]]);failure152(fn()=>$client->distribute('40',$nationalTaxId));nationalCheck(count($GLOBALS['transport152Handles'])===1,'exhausted time budget returns to durable queue');
    reset152([['errno'=>56,'seconds'=>30],$good]);$client->distribute('40',$nationalTaxId);nationalCheck($GLOBALS['transport152Handles'][1]->options[CURLOPT_TIMEOUT]<=10,'remaining shared timeout bounds second attempt');
    reset152([['errno'=>56],['errno'=>56]]);$e=failure152(fn()=>$client->distribute('40',$nationalTaxId));nationalCheck(count($GLOBALS['transport152Handles'])===2&&SyncRecovery::classify($e,1)['retry'],'persistent outage exits short retry and stays recoverable');
    reset152([['errno'=>18,'status'=>200,'body'=>'partial'],['errno'=>56,'status'=>200,'body'=>'partial']]);$e=failure152(fn()=>$client->distribute('40',$nationalTaxId));nationalCheck(SyncRecovery::classify($e,9)['kind']==='temporary'&&SyncRecovery::classify($e,9)['code']==='SYNC_TRANSPORT','partial 200 never becomes completion or permanent rejection');
    foreach([['status'=>200,'body'=>'not-json'],['status'=>403,'body'=>'forbidden'],['status'=>429,'body'=>'limited','headers'=>['Retry-After: 240']],response152([], $env)] as $reply){reset152([$reply]);try{$client->distribute('40',$nationalTaxId);}catch(ApiException $e){}nationalCheck(count($GLOBALS['transport152Handles'])===1,'complete HTTP responses do not trigger immediate retry');}
    $invalid=$good;$decoded=json_decode($invalid['body'],true);$decoded['LoteDFe'][0]['NSU']='39';$invalid['body']=json_encode($decoded);reset152([['errno'=>56],$invalid]);failure152(fn()=>$client->distribute('40',$nationalTaxId));nationalCheck(count($GLOBALS['transport152Handles'])===2,'recovered transport still validates NSU');
}
// Real queue/service/encrypted repository; only network and SQL adapters are synthetic.
final class Transport152Model {
    public NationalFixtureDatabase $db;private array $locks=[];
    public function __construct(public NationalFixtureModel $base){$this->db=$base->db;}
    public function __call($n,$a){return $this->base->$n(...$a);}
    public function lock($n,callable $fn){if(isset($this->locks[$n]))throw new RuntimeException('LOCKED');$this->locks[$n]=true;try{return $fn();}finally{unset($this->locks[$n]);}}
}
foreach(['11222333000181','12345678000195'] as $tax){foreach(['1','2'] as $env){
    $nationalPrefix='transport152_'.$tax.'_'.$env.'_';$nationalTaxId=$tax;$now=time();
    $base=new NationalFixtureModel(new NationalFixtureDatabase(),$tax,nationalPfx($tax));$base->configuration['environment']=$env;$m=new Transport152Model($base);
    $m->db->tables[db_prefix().'staff']=[['staffid'=>7,'active'=>1,'admin'=>1]];
    $clock=function()use(&$now){return $now;};$service=new NationalService($m,fn($e,$c)=>new DistributionClient($e,$c),$clock);
    $repo=new NationalRepository($m);$q=new SyncQueue($m,$service,static function(){},$clock);$q->start($env,'full');
    $one=nationalNote(1,$tax,'11144477735',$env);$two=nationalNote(2,$tax,'11144477735',$env);
    reset152([response152([$one],$env)]);$q->run(1,true);$prior=$m->db->tables[db_prefix().'nfse_nacional_national_documents'];
    reset152([['errno'=>56],['errno'=>56]]);$q->run(1,true);
    nationalCheck($repo->state($env)['last_nsu']==='1'&&$m->db->tables[db_prefix().'nfse_nacional_national_documents']===$prior,'failed retries preserve confirmed NSU and existing notes');
    $state=$q->state($env);nationalCheck($state['status']==='waiting'&&$state['recovery_kind']==='temporary','persistent interruption schedules durable recovery');
    reset152([]);$q->run(1,true);nationalCheck(!$GLOBALS['transport152Handles'],'queue cannot anticipate cooldown');
    $now=strtotime($state['next_run_at'].' UTC');$q=new SyncQueue($m,$service,static function(){},$clock);
    reset152([['errno'=>56],response152([$two],$env)]);$q->run(1,false);
    nationalCheck($repo->state($env)['last_nsu']==='2'&&$repo->xml(1)===$one['xml']&&$repo->xml(2)===$two['xml'],'cron resumes automatically and archives intact XMLs without skipping NSU');
    nationalCheck($q->state($env)['failures']===0&&$q->state($env)['processed']===2,'recovery clears transient state without duplicate counting');
    reset152([response152([],$env)]);$q->run(1,false);nationalCheck($q->state($env)['status']==='completed','only explicit fiscal absence completes sync');
}}
echo "OK: $checks verificações de reconexão, limites, TLS, cron, isolamento e preservação de notas/NSU.\n";
}
