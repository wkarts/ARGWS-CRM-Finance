<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); try { require __DIR__.'/national_service_test.php'; } finally { ob_end_clean(); }
use NfseNacional\{ApiException,Certificate,DistributionClient,FiscalEvent,FiscalEventException,NationalRepository,NationalService,OperationalLog,RegisteredEventSignature,SyncQueue,XmlSigner};
$checks=0;
final class Recovery148Model {
    public NationalFixtureDatabase $db; private array $locks=[];
    public function __construct(public NationalFixtureModel $base){$this->db=$base->db;}
    public function __call($name,$args){return $this->base->$name(...$args);}
    public function lock($name,callable $fn){if(isset($this->locks[$name])){throw new RuntimeException('LOCKED');}$this->locks[$name]=true;try{return $fn();}finally{unset($this->locks[$name]);}}
}
function event148(string $key,string $environment,string $requestId): string {
    $item=nationalEvent($key,17,'105102',$environment);
    $doc=XmlSigner::loadSafe($item['xml']);$xp=new DOMXPath($doc);$xp->registerNamespace('n',XmlSigner::NFSE_NS);
    $xp->query('/n:evento')->item(0)->setAttribute('versao','1.00');
    $xp->query('/n:evento/n:infEvento/n:nSeqEvento')->item(0)->textContent='0';
    $request=$xp->query('//n:infPedReg')->item(0);$request->setAttribute('Id',$requestId);
    $request->insertBefore($doc->createElementNS(XmlSigner::NFSE_NS,'nPedRegEvento','0'),$xp->query('//n:e105102')->item(0));
    return $doc->saveXML();
}
require __DIR__ . '/fixtures/RegisteredEvent148.php';
$pfx148=nationalPfx($nationalTaxId);$cert148=Certificate::fromPkcs12($pfx148,'offline',$nationalTaxId);
$key148=nationalNote(1,$nationalTaxId,'52998224725','1')['access_key'];
foreach(['sha1','sha256','sha512'] as $hash){foreach([false,true] as $exclusive){
 $xml=sign148(event148($key148,'1','PRE0'),$cert148,$hash,$exclusive);
 nationalCheck(RegisteredEventSignature::verify(XmlSigner::loadSafe($xml)),'assinatura real RSA/'.$hash.'/'.(int)$exclusive);
 $parsed=FiscalEvent::fromXml($xml,$key148,'1');nationalCheck($parsed['request_identity_recovery']==='registered_signature'&&$parsed['xml']===$xml,'recuperação por assinatura mantém todos os bytes');
 nationalCheck($parsed['sequence']===0&&$parsed['request_number']===0&&FiscalEvent::matchesSequence($parsed,1),'sequência histórica permanece zero e consulta corresponde à ocorrência 1');
}}
foreach(['','0','pedido-1234','PRE0','PRE'.$key148.'1051020000'] as $id){
 $raw=event148($key148,'1',$id);nationalReject(fn()=>FiscalEvent::fromXml($raw,$key148,'1'),'identificador alternativo não é aceito com assinatura fictícia');
 $signed=sign148($raw,$cert148);nationalCheck(FiscalEvent::fromXml($signed,$key148,'1')['request_identity_recovery']==='registered_signature','identificador alternativo correlacionado por registro assinado');
}
foreach(['0','00','1','01'] as $suffix){$raw=event148($key148,'1','PRE'.$key148.'105102'.$suffix);nationalCheck(FiscalEvent::fromXml($raw,$key148,'1')['request_identity_recovery']==='numeric_suffix','sufixo numericamente equivalente preservado');}
foreach(['PRE'.str_repeat('9',50).'105102001','PRE'.$key148.'101101001','PRE'.$key148.'105102002'] as $id){
 $raw=event148($key148,'1',$id);nationalReject(fn()=>FiscalEvent::fromXml($raw,$key148,'1'),'divergência auxiliar sem comprovação do registro continua recusada');
 $signed=sign148(event148($key148,'1',$id),$cert148);nationalCheck(RegisteredEventSignature::verify(XmlSigner::loadSafe($signed)),'fixture divergente tem assinatura íntegra');
 nationalCheck(FiscalEvent::fromXml($signed,$key148,'1')['request_identity_recovery']==='registered_signature','identificador auxiliar divergente tem recuperação apenas pelo registro completo assinado e campos fiscais correlacionados');
}
$valid148=sign148(event148($key148,'1','pedido-1234'),$cert148);
$mutations=[
 str_replace('Teste offline','Conteúdo alterado',$valid148),
 str_replace('<nSeqEvento>0</nSeqEvento>','<nSeqEvento>1</nSeqEvento>',$valid148),
 str_replace('URI="#EVT','URI="https://example.invalid/EVT',$valid148),
 preg_replace('/(<DigestValue>)[^<]+/','$1'.base64_encode(str_repeat('x',32)),$valid148),
 preg_replace('/(<SignatureValue>)[^<]+/','$1'.base64_encode(str_repeat('x',256)),$valid148),
 str_replace('rsa-sha256','hmac-sha256',$valid148),
 str_replace('xmlenc#sha256','xmlenc#md5',$valid148),
 str_replace('xml-c14n-20010315','REC-xslt-19991116',$valid148),
 str_replace('</SignedInfo>','<Reference URI="#pedido-1234"/></SignedInfo>',$valid148),
 str_replace('</SignatureMethod>','<Parameter/></SignatureMethod>',$valid148),
 str_replace('</CanonicalizationMethod>','<Parameter/></CanonicalizationMethod>',$valid148),
 str_replace('</infEvento>','<extra Id="pedido-1234"/></infEvento>',$valid148),
];
foreach($mutations as $bad){if($bad===$valid148){continue;}nationalCheck(!RegisteredEventSignature::verify(XmlSigner::loadSafe($bad)),'tamper ou algoritmo fora do perfil não valida');nationalReject(fn()=>FiscalEvent::fromXml($bad,$key148,'1'),'falha criptográfica nunca libera evento');}
// A duplicate ID remains forbidden even when a fresh signature covers the malicious structure.
$duplicate=sign148(str_replace('</infEvento>','<extra Id="pedido-1234"/></infEvento>',event148($key148,'1','pedido-1234')),$cert148);
nationalCheck(!RegisteredEventSignature::verify(XmlSigner::loadSafe($duplicate)),'identidades duplicadas rejeitadas antes da resolução de referência');
foreach(['<tpAmb>1</tpAmb>'=>'<tpAmb>2</tpAmb>','<e105102>'=>'<e101101>'] as $a=>$b){$raw=str_replace($a,$b,event148($key148,'1','pedido-1234'));if($a==='<e105102>'){$raw=str_replace('</e105102>','</e101101>',$raw);}$signed=sign148($raw,$cert148);nationalReject(fn()=>FiscalEvent::fromXml($signed,$key148,'1'),'assinatura não substitui conferência do ambiente ou do tipo');}
foreach([
 str_replace('<chNFSe>'.$key148,'<chNFSe>'.str_repeat('9',50),event148($key148,'1','pedido-1234')),
 str_replace('Id="EVT'.$key148,'Id="EVT'.str_repeat('9',50),event148($key148,'1','pedido-1234')),
 str_replace('<nPedRegEvento>0</nPedRegEvento>','<nPedRegEvento>2</nPedRegEvento>',event148($key148,'1','pedido-1234')),
] as $raw){$signed=sign148($raw,$cert148);nationalReject(fn()=>FiscalEvent::fromXml($signed,$key148,'1'),'chave fiscal, chave EVT ou número de ocorrência divergentes continuam recusados mesmo assinados');}
$otherCert=Certificate::fromPkcs12(nationalPfx($nationalTaxId),'offline',$nationalTaxId);
$badCert=preg_replace('~<X509Certificate>.*?</X509Certificate>~s','<X509Certificate>'.preg_replace('/-----[^-]+-----|\s/','',$otherCert->certificatePem()).'</X509Certificate>',$valid148);
nationalCheck(!RegisteredEventSignature::verify(XmlSigner::loadSafe($badCert)),'certificado de outra chave não comprova a assinatura');
try{FiscalEvent::fromXml(event148($key148,'1','PRE'.$key148.'105102002'),$key148,'1');throw new LogicException('expected');}catch(FiscalEventException $error){
 $diagnostic=OperationalLog::sanitize($error->diagnostics());nationalCheck($diagnostic['event_request_id_shape']==='structured'&&$diagnostic['event_request_id_suffix']==='002'&&$diagnostic['event_identity_reason']==='conflicting_identity','diagnóstico informa a dimensão exata da divergência');
 nationalCheck(!str_contains(json_encode($diagnostic),$key148)&&!str_contains(json_encode($diagnostic),'PRE'),'diagnóstico não expõe chave nem identificador');
}
nationalCheck(OperationalLog::sanitize(['event_request_id_shape'=>'SECRET','event_identity_reason'=>'SECRET','event_request_id_suffix'=>$key148,'event_request_id_length'=>514])===[],'campos diagnósticos não permitem dados arbitrários');

foreach(['company_a_148_'=>'11222333000181','company_b_148_'=>'11444777000161'] as $tenant=>$nationalTaxId){
 $tenantPfx=nationalPfx($nationalTaxId);
 foreach(['1','2'] as $env){
 $nationalPrefix=$tenant.$env.'_';$now=time();$responses=[];$calls=[];$observed=[];
 $base=new NationalFixtureModel(new NationalFixtureDatabase(),$nationalTaxId,$tenantPfx);$base->configuration['environment']=$env;$model148=new Recovery148Model($base);$db=$model148->db;
 $db->tables[db_prefix().'staff']=[['staffid'=>7,'active'=>1,'admin'=>1]];
 $clock=function()use(&$now){return $now;};$repo=new NationalRepository($model148);
 $service=new NationalService($model148,function($environment,$certificate)use(&$responses,&$calls,&$observed){return new DistributionClient($environment,$certificate,function($method,$url)use(&$responses,&$calls){$calls[]=[$method,$url,NfseNacional\AutomationContext::current()!==null];return array_shift($responses);},function($event)use(&$observed){$observed[]=OperationalLog::sanitize($event);});},$clock);
 $queue148=new SyncQueue($model148,$service,static function(){},$clock);$queue148->start($env,'full');
 $runs=db_prefix().'nfse_nacional_sync_runs';$notes=db_prefix().'nfse_nacional_national_documents';$events=db_prefix().'nfse_nacional_national_events';
 // Simulate the already persisted 1.4.6 pause from the attached log, without changing its cursor.
 $db->tables[$runs][0]=array_replace($db->tables[$runs][0],['status'=>'failed','failures'=>3,'recovery_kind'=>'document','recovery_code'=>'SYNC_EVENT_IDENTITY','recovery_version'=>'1.4.6']);
 $cursorBefore=$repo->state($env)['last_nsu'];$snapshot=$db->tables;
 nationalCheck($queue148->state($env)['automatic_recovery']&&$db->tables===$snapshot,'nova versão sinaliza retomada sem escrever em consulta de tela');
 $responses[]=['status'=>503,'headers'=>['Retry-After'=>'300'],'body'=>'temporarily unavailable'];$queue148->run(1,false);
 nationalCheck($queue148->state($env)['status']==='waiting'&&$repo->state($env)['last_nsu']===$cursorBefore,'retomada automática respeita indisponibilidade sem alterar cursor');
 $items=[];for($n=1;$n<=50;++$n){$items[]=nationalNote($n,$nationalTaxId,'52998224725',$env);}
 $key=$items[0]['access_key'];$event=nationalEvent($key,17,'105102',$env);$event['xml']=sign148(event148($key,$env,'pedido-1234'),$cert148);$items[16]=$event;
 $now=strtotime($queue148->state($env)['next_run_at'].' UTC');$db->failWriteAfter=14;$responses[]=response148($items,$env);$queue148->run(1,false);
 nationalCheck($repo->state($env)['last_nsu']===$cursorBefore&&empty($db->tables[$notes])&&empty($db->tables[$events]),'erro de gravação desfaz lote inteiro inclusive documentos anteriores ao NSU 17');
 nationalCheck($queue148->state($env)['status']==='waiting'&&$queue148->state($env)['recovery_kind']==='storage','erro temporário de gravação agenda nova tentativa');
 $now=strtotime($queue148->state($env)['next_run_at'].' UTC');$responses[]=response148($items,$env);$queue148=new SyncQueue($model148,$service,static function(){},$clock);$queue148->run(1,false);
 nationalCheck($repo->state($env)['last_nsu']==='50'&&$queue148->state($env)['status']==='pending','worker retoma sozinho e confirma somente o lote completo');
 nationalCheck(count($db->tables[$notes])===49&&count($db->tables[$events])===1,'todas as 49 notas e o evento 17 arquivados');
 nationalCheck($repo->xml(1)===$items[0]['xml']&&$repo->document(1)['status']==='cancelled','XML original preservado e situação reconhecida pelo evento');
 nationalCheck($model148->crypto()->decrypt($db->tables[$events][0]['xml_enc'])===$event['xml'],'evento alternativo persistido byte a byte');
 $eventReply=['status'=>200,'body'=>json_encode(['tipoAmbiente'=>(int)$env,'eventos'=>[['chaveAcesso'=>$key,'tipoEvento'=>'105102','numeroPedidoRegistroEvento'=>0,'arquivoXml'=>base64_encode(gzencode($event['xml']))]]])];
 $eventClient=new NfseNacional\EventClient($env,$cert148,fn()=>$eventReply);
 nationalCheck($eventClient->find($key,'105102',1)['xml']===$event['xml'],'consulta de evento compartilha a mesma recuperação e não reescreve XML');
 nationalReject(fn()=>$eventClient->find($key,'105102',2),'recuperação não confirma outra ocorrência consultada');
 nationalCheck(str_starts_with($service->pdf(1),'%PDF-'),'DANFSe aceita o evento recuperado no acervo');
 nationalCheck((end($observed)['recovered_request_identity_events']??0)===1,'recuperação de identidade registrada no diagnóstico');
 $repeated=$event;$repeated['nsu']='51';$responses[]=response148([$repeated],$env);$queue148->run(1,false);
 nationalCheck($repo->state($env)['last_nsu']==='51'&&count($db->tables[$events])===1&&count($db->tables[$notes])===49,'retomada idempotente sem duplicação ou perda');
 $responses[]=response148([],$env);$queue148->run(1,false);nationalCheck($queue148->state($env)['status']==='completed','conclusão somente após resposta nacional de ausência');
 nationalCheck(array_unique(array_column($calls,0))===['GET']&&!in_array(false,array_column($calls,2),true),'somente leitura do ADN sob contexto autorizado do cron');
 nationalCheck(count(array_filter($calls,static fn($call)=>str_contains($call[1],'/DFe/0')))==3,'todas as tentativas anteriores à confirmação consultam o mesmo cursor zero');
 $dbState=$db->tables;$nationalPrefix.='foreign_';$queue148->run(1,false);nationalCheck($db->tables===$dbState,'worker não atravessa o contexto de outra empresa');$nationalPrefix=$tenant.$env.'_';
}}
class App_module_migration {}
require dirname(__DIR__).'/migrations/148_version_148.php';
$migration=new Migration_Version_148();$before=$db->tables;$migration->up();$migration->up();
nationalCheck($db->tables===$before,'migração de continuidade não altera dados nem NSU');
echo "OK: $checks verificações de identidade do evento, assinatura, recuperação global, isolamento, rollback, retomada e NSU.\n";
