<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); try { require __DIR__.'/national_service_test.php'; } finally { ob_end_clean(); }
use NfseNacional\{ApiException,DistributionClient,NationalRepository,NationalService,SyncQueue,SyncRecovery,SyncFailure,OperationalLog};
$checks=0;
final class Recovery146Model {
    public NationalFixtureDatabase $db; private array $locks=[];
    public function __construct(public NationalFixtureModel $base) { $this->db=$base->db; }
    public function __call($name,$args) { return $this->base->$name(...$args); }
    public function lock($name,callable $fn) { if(isset($this->locks[$name])){throw new RuntimeException('LOCKED');}$this->locks[$name]=true;try{return $fn();}finally{unset($this->locks[$name]);} }
}
function reply146(array $items,string $env): array {
    $lot=[];foreach($items as $item){$lot[]=['NSU'=>$item['nsu'],'TipoDocumento'=>$item['type']==='event'?'EVENTO':'NFSE','ChaveAcesso'=>$item['access_key'],'ArquivoXml'=>base64_encode(gzencode($item['xml']))];}
    return ['status'=>200,'headers'=>[],'body'=>json_encode(['TipoAmbiente'=>$env==='1'?'PRODUCAO':'HOMOLOGACAO',
        'StatusProcessamento'=>$lot?'DOCUMENTOS_LOCALIZADOS':'NENHUM_DOCUMENTO_LOCALIZADO','Erros'=>[],'Alertas'=>[],'LoteDFe'=>$lot])];
}
foreach(['1','2'] as $environment){
    $nationalPrefix='recover146_'.$environment.'_';$now=time();$responses=[];$requests=[];$diagnostics=[];
    $base=new NationalFixtureModel(new NationalFixtureDatabase(),$nationalTaxId,nationalPfx($nationalTaxId));$base->configuration['environment']=$environment;
    $m=new Recovery146Model($base);$db=$m->db;$db->tables[db_prefix().'staff']=[['staffid'=>7,'active'=>1,'admin'=>1]];
    $clock=function()use(&$now){return $now;};
    $service=new NationalService($m,function($env,$certificate)use(&$responses,&$requests){return new DistributionClient($env,$certificate,function($method,$url)use(&$responses,&$requests){
        $requests[]=[$method,$url,\NfseNacional\AutomationContext::current()!==null];$r=array_shift($responses);if($r instanceof Throwable){throw $r;}if(!is_array($r)){throw new LogicException('NO_RESPONSE');}return $r;
    });},$clock);
    $observer=function($message,$context)use(&$diagnostics){$diagnostics[]=OperationalLog::sanitize($context);};
    $q=new SyncQueue($m,$service,$observer,$clock);$repo=new NationalRepository($m);$table=db_prefix().'nfse_nacional_sync_runs';
    $q->start($environment,'period','2026-11-01','2026-11-30');
    $baselineNote=nationalNote(1,$nationalTaxId,'11144477735',$environment);$responses[] = reply146([$baselineNote],$environment);$q->run(1,true);
    nationalCheck($repo->state($environment)['last_nsu']==='1','lote inicial confirmado');
    $beforeNotes=$db->tables[db_prefix().'nfse_nacional_national_documents'];
    for($i=1;$i<=8;$i++){
        $responses[]=['status'=>503,'body'=>'<html>indisponível</html>','headers'=>$i===3?['Retry-After'=>'7200']:[]];
        $q=new SyncQueue($m,$service,$observer,$clock);$q->run(1,true);$run=$q->state($environment);
        nationalCheck($run['status']==='waiting'&&$run['recovery_kind']==='temporary'&&$run['failures']===$i,'falha temporária continua recuperável após cinco tentativas');
        $due=strtotime($run['next_run_at'].' UTC');$delay=max($i===3?7200:0,min(3600,60*(2**min(6,$i-1))));
        nationalCheck($due===$now+$delay,'intervalo progressivo e Retry-After respeitados');
        $count=count($requests);$snapshot=$db->tables;$q->state($environment);nationalCheck($snapshot===$db->tables,'consulta de progresso não altera a fila');
        $q->start($environment,'period');$q->run(1,true);
        nationalCheck(count($requests)===$count&&$q->state($environment)['failures']===$i,'Retomar manual não burla intervalo nem zera falhas temporárias');
        nationalCheck($repo->state($environment)['last_nsu']==='1'&&$db->tables[db_prefix().'nfse_nacional_national_documents']===$beforeNotes,'falha não altera XML ou NSU confirmado');
        $now=$due;
    }
    $newNote=nationalNote(2,$nationalTaxId,'11144477735',$environment);$event=nationalEvent($newNote['access_key'],3,'105102',$environment);
    $event['xml']=str_replace(['<nSeqEvento>1</nSeqEvento>','</chNFSe>'],['<nSeqEvento>0</nSeqEvento>','</chNFSe><nPedRegEvento>0</nPedRegEvento>'],$event['xml']);
    $responses[]=reply146([$newNote,$event],$environment);$q->run(1,true);$run=$q->state($environment);
    nationalCheck($run['status']==='pending'&&$run['failures']===0&&$run['recovery_kind']===''&&$repo->state($environment)['last_nsu']==='3','recuperação automática importa nota e evento histórico conhecido, sem clique');
    nationalCheck($repo->xml(1)===$baselineNote['xml']&&$repo->document(2)['status']==='cancelled','nota anterior preservada e evento 1.4.5 aplicado');
    $stored=$db->tables[db_prefix().'nfse_nacional_national_events'][0];nationalCheck($m->crypto()->decrypt($stored['xml_enc'])===$event['xml'],'XML do evento permanece idêntico');
    nationalCheck($run['date_from']==='2026-11-01'&&$run['date_to']==='2026-11-30','período preservado nas retomadas');
    $responses[]=reply146([],$environment);$q->run(1,true);nationalCheck($q->state($environment)['status']==='completed','execução termina somente quando ADN confirma ausência');
    $count=count($requests);$q->run(1,true);nationalCheck(count($requests)===$count,'execução concluída não é reaberta automaticamente');
    $now+=3601;$q->start($environment,'full');
    $bad=nationalNote(4,$nationalTaxId,'11144477735',$environment);$bad['xml']=str_replace('<cStat>100</cStat>','<cStat>999</cStat>',$bad['xml']);
    $responses[]=reply146([$bad],$environment);$q->run(1,true);$run=$q->state($environment);
    nationalCheck($run['status']==='failed'&&$run['recovery_kind']==='document'&&$run['next_attempt_at']===null,'divergência fiscal fica em revisão sem fingir próxima tentativa');
    $count=count($requests);$now+=90000;$q->run(1,true);nationalCheck(count($requests)===$count&&$repo->state($environment)['last_nsu']==='3','documento desconhecido não é pulado nem repetido indefinidamente');
    $db->tables[$table][0]['recovery_version']='1.4.5';$snapshot=$db->tables;$run=$q->state($environment);
    nationalCheck($run['automatic_recovery']&&$db->tables===$snapshot,'atualização sinaliza reavaliação sem gravar no GET');
    $responses[]=reply146([$bad],$environment);$q->run(1,true);$count=count($requests);$q->run(1,true);
    nationalCheck(count($requests)===$count&&!$q->state($environment)['automatic_recovery'],'mesmo formato desconhecido é reavaliado uma vez por versão');
    $db->tables[$table][0]['recovery_version']='1.4.5';$responses[]=reply146([nationalNote(4,$nationalTaxId,'11144477735',$environment)],$environment);$q->run(1,true);
    nationalCheck($repo->state($environment)['last_nsu']==='4'&&$q->state($environment)['status']==='pending','versão compatível retoma exatamente do último NSU confirmado');
    $db->tables[$table][0]['status']='failed';$db->tables[$table][0]['failures']=5;
    unset($db->tables[$table][0]['recovery_kind'],$db->tables[$table][0]['recovery_version']);
    $responses[]=reply146([nationalNote(5,$nationalTaxId,'11144477735',$environment)],$environment);$q->run(1,false);
    nationalCheck($repo->state($environment)['last_nsu']==='5','execução antiga sem metadados de recuperação é retomada uma vez');
    nationalCheck(end($requests)[2]===true&&\NfseNacional\AutomationContext::current()===null,'cron reavalia sob delegação da empresa e encerra o contexto');
    $good=reply146([nationalNote(6,$nationalTaxId,'11144477735',$environment),nationalNote(7,$nationalTaxId,'11144477735',$environment)],$environment);
    $archiveBefore=$db->tables[db_prefix().'nfse_nacional_national_documents'];$db->failWriteAfter=3;$responses[]=$good;$q->run(1,true);
    nationalCheck($q->state($environment)['recovery_kind']==='storage'&&$q->state($environment)['status']==='waiting','falha real durante persistência agenda recuperação limitada');
    nationalCheck($repo->state($environment)['last_nsu']==='5'&&$db->tables[db_prefix().'nfse_nacional_national_documents']===$archiveBefore,'rollback após inserção parcial preserva exatamente notas e NSU');
    $now=strtotime($q->state($environment)['next_run_at'].' UTC');$responses[]=$good;$q=new SyncQueue($m,$service,$observer,$clock);$q->run(1,false);
    nationalCheck($repo->state($environment)['last_nsu']==='7'&&$repo->document(1)['xml_hash']===hash('sha256',$baselineNote['xml']),'outro worker retoma do cursor persistido após falha do banco');
    $db->tables[$table][0]['processed']=0;$db->tables[$table][0]['batches']=0;$db->tables[$table][0]['status']='running';
    nationalCheck($q->state($environment)['processed']===$repo->state($environment)['processed_count']-$db->tables[$table][0]['baseline_processed'],'progresso recupera confirmação após interrupção do worker');
    $responses[]=['status'=>401,'headers'=>[],'body'=>'acesso negado'];$q->run(1,true);
    nationalCheck($q->state($environment)['recovery_kind']==='credentials'&&$q->state($environment)['status']==='failed','credencial rejeitada exige revisão');
    $db->tables[$table][0]['recovery_version']='1.4.5';$count=count($requests);$q->run(1,true);nationalCheck(count($requests)===$count,'atualização não burla bloqueio de credenciais');
    $q->start($environment,'full');$db->tables[db_prefix().'staff'][0]['active']=0;$q->run(1,true);
    nationalCheck(count($requests)===$count&&$q->state($environment)['recovery_kind']==='credentials','usuário inativo não mantém autorização da execução');
    $db->tables[db_prefix().'staff'][0]['active']=1;$q->start($environment,'full');
    $scope=$db->tables[$table][0]['scope'];$db->tables[$table][0]['scope']=str_repeat('f',64);$q->run(1,true);
    nationalCheck(count($requests)===$count,'escopo de outra empresa não é processado');$db->tables[$table][0]['scope']=$scope;
    $base->configuration['environment']=$environment==='1'?'2':'1';$q->run(1,true);nationalCheck(count($requests)===$count,'ambiente inativo não é processado');$base->configuration['environment']=$environment;
    nationalCheck(array_unique(array_column($requests,0))===['GET'],'recuperação só consulta documentos, sem transmissão ou cancelamento');
    nationalCheck(($diagnostics[0]['retry_attempt']??0)===1&&($diagnostics[0]['recovery_kind']??'')==='temporary','diagnóstico registra decisão e tentativa sem XML');
}

foreach([0,408,425,429,500,502,503,504] as $status){$d=SyncRecovery::classify(new ApiException('safe',$status,true),99);nationalCheck($d['retry']&&$d['delay']===3600,'transitório continua após longas indisponibilidades HTTP '.$status);}
foreach(['E999','E2214'] as $code){nationalCheck(SyncRecovery::classify(new ApiException('safe',200,false,[['code'=>$code]]),12)['retry'],'falha temporária fiscal conhecida '.$code);}
foreach(['E2210','E2211','E2212','E2213','E2241','E2243','E2245','E2244','E2246','E2247'] as $code){nationalCheck(!SyncRecovery::classify(new ApiException('safe',200,false,[['code'=>$code]]),1)['retry'],'rejeição de credenciais/parâmetros não é ignorada '.$code);}
foreach(['adn_transport_tls_verification','adn_transport_certificate','adn_configuration','adn_transport_response_limit'] as $category){nationalCheck(!SyncRecovery::classify(new ApiException('safe',0,true,[],null,$category),1)['retry'],'TLS e configuração mantêm validações '.$category);}
$responseError=new ApiException('safe',200,true,[],null,'adn_json_decode');
nationalCheck(SyncRecovery::classify($responseError,3)['retry']&&!SyncRecovery::classify($responseError,4)['retry'],'resposta ilegível tem tentativas limitadas');
$storageError=new SyncFailure('persistence',new RuntimeException('SQL_SECRET'));
nationalCheck(SyncRecovery::classify($storageError,3)['retry']&&!SyncRecovery::classify($storageError,4)['retry'],'falha de banco é retomada com limite');
nationalCheck(!SyncRecovery::classify(new RuntimeException('SECRET'),1)['retry'],'erro interno desconhecido não inicia repetição ilimitada');
nationalCheck(SyncRecovery::classify(new ApiException('safe',503,true,[],null,'',[],7200),50)['delay']===7200,'Retry-After maior que teto local permanece respeitado');
echo "OK: $checks verificações de recuperação automática, períodos, isolamento, retomada persistente, falhas conhecidas e NSU confirmado.\n";
