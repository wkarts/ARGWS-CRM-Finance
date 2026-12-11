<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); require __DIR__ . '/service_test.php'; ob_end_clean();
use NfseNacional\{IntegrationProfile,Config,DpsBuilder,XmlSigner,Certificate,ApiClient,Service,EventRequest,EventClient,NfseDocument};

$certificate = Certificate::fromPkcs12($pfx, 'only-in-memory', '11222333000181');
$builder = new DpsBuilder();
assertion(IntegrationProfile::selected(['environment'=>'1'], '1') === '1.01', 'Atualização mantém produção legada em 1.01');
assertion(IntegrationProfile::selected(['integration_layout'=>'latest'], '1') === '1.02', 'Mais recente resolve para um contrato suportado explícito');
assertion(IntegrationProfile::selected(['integration_layout'=>'1.01'], '2') === '1.01', 'Homologação usa a mesma escolha de leiaute');
expectFailure(fn()=>Config::sanitize(['integration_layout'=>'1.03']), 'Versão desconhecida não pode ser salva');
$original = $draft; $original['issued_at']=date('c');
foreach ([['1','1.01','https://sefin.nfse.gov.br/SefinNacional'], ['1','1.02','https://sefin.nfse.gov.br/v2'], ['2','1.01','https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional'], ['2','1.02','https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional']] as [$environment,$version,$base]) {
    $draft = $original; $draft['environment']=$environment; $draft['layout_version']=$version;
    foreach (['0','1'] as $ibsEnabled) {
        $draft['ibscbs']=['enabled'=>$ibsEnabled,'operation_indicator'=>'100301','destination_indicator'=>'0','cst'=>'000','class_code'=>'000001','final_consumer'=>'1','purpose'=>'0'];
        $signed=XmlSigner::sign($builder->build($draft,'1','19'),$certificate);
        assertion(!$builder->validateSchema($signed,$environment), 'Ambiente '.$environment.' leiaute '.$version.' valida no XSD incluído, IBS/CBS='.$ibsEnabled.': '.implode('; ',$builder->validateSchema($signed,$environment)));
        assertion(IntegrationProfile::xmlVersion($signed)===$version && XmlSigner::verify($signed),'Versão explícita mantém assinatura válida');
        $doc=XmlSigner::loadSafe($signed);$xp=new DOMXPath($doc);$xp->registerNamespace('n',XmlSigner::NFSE_NS);
        assertion($xp->query('/n:DPS/n:infDPS/n:finNFSe')->length===($environment==='1'&&$version==='1.01'?0:1),'Posição de finNFSe acompanha o pacote da combinação escolhida');
        if($ibsEnabled==='1') { assertion($xp->query('/n:DPS/n:infDPS/n:IBSCBS/n:valores/n:trib/n:CST')->length===($environment==='1'&&$version==='1.01'?0:1),'CST na estrutura correspondente'); }
    }
    $calls=[];
    $client=new ApiClient($environment,$certificate,function($method,$url)use(&$calls){$calls[]=[$method,$url];return ['status'=>400,'body'=>json_encode(['erros'=>[['codigo'=>'E0008','descricao'=>'Teste offline']]])];},null,$version);
    foreach ([fn()=>$client->submit($signed),fn()=>$client->findByDps(DpsBuilder::identifier($draft['provider'],'1','19')),fn()=>$client->fetch(str_repeat('1',50)),fn()=>$client->getEvents(str_repeat('1',50))] as $op) { expectFailure($op,'Resposta fiscal sintética preservada'); }
    assertion(count($calls)===4 && count(array_filter($calls,fn($c)=>str_starts_with($c[1],$base.'/')))===4,'Emissão, consulta DPS, XML e eventos usam a mesma API '.$version);
    $wrong=new ApiClient($environment,$certificate,function()use(&$calls){$calls[]=['UNEXPECTED'];return [];},null,$version==='1.01'?'1.02':'1.01');
    expectFailure(fn()=>$wrong->submit($signed),'Mistura de contrato bloqueada antes da rede');
    assertion(count($calls)===4,'Nenhum POST para API de outro contrato');

    // A pending document keeps both endpoint and exact signed bytes after settings change.
    $draft['ibscbs']['enabled']='0'; $m=new ServiceMemoryModel($draft,$pfx,'only-in-memory');$m->config['production_enabled']='1';
    $requests=[];$factories=[];
    $s=new Service($m,function($env,$cert,$v)use(&$requests,&$factories){$factories[]=$v;return new ApiClient($env,$cert,function($method,$url,$body)use(&$requests,$env){
        $requests[]=[$method,$url,$body];
        if($method==='POST'){return ['status'=>503,'body'=>'temporarily unavailable'];}
        return ['status'=>404,'body'=>json_encode(['tipoAmbiente'=>(int)$env,'erro'=>['codigo'=>'E2404','descricao'=>'Não foi gerada uma NFS-e com o identificador de DPS informado']])];
    },null,$v);});
    expectFailure(fn()=>$s->transmit(1),'Tentativa incerta preserva DPS '.$version);
    $stored=$m->doc['request_enc'];$number=$m->doc['dps_id'];$m->config['integration_layout']=$version==='1.01'?'1.02':'1.01';
    expectFailure(fn()=>$s->retrySame(1),'Reenvio explícito preserva versão após troca de configuração');
    $posts=array_values(array_filter($requests,fn($r)=>$r[0]==='POST'));
    assertion(count($posts)===2 && $posts[0][2]===$posts[1][2] && $m->crypto()->decrypt($m->doc['request_enc'])===$m->crypto()->decrypt($stored) && $m->doc['dps_id']===$number,'Reenvio preserva XML assinado e identidade');
    assertion($factories===[$version,$version] && count(array_filter($requests,fn($r)=>str_starts_with($r[1],$base.'/')))===count($requests),'Configuração nova não redireciona documento pendente');
    // Recover the contract of a pre-upgrade row that has no pin, including corrected drafts.
    $legacy=$m->doc;$d=Nfse_nacional_model::decode($legacy['draft_json']);unset($d['layout_version']);$legacy['draft_json']=json_encode($d);
    $legacy['fiscal_meta_json']=json_encode(['last_submitted_dps_enc'=>$legacy['request_enc']]);$legacy['request_enc']=null;
    assertion(IntegrationProfile::document($legacy,fn($x)=>$m->crypto()->decrypt($x))===$version,'DPS arquivada determina contrato de registro legado');

    $response=authorizedResponse($signed);$xml=ApiClient::decodeXml($response);$note=new NfseDocument($xml);
    $event=EventRequest::build($note,'11222333000181','101101','2','Serviço não prestado, teste offline',$certificate,null,$version);
    assertion(EventRequest::verify($event) && IntegrationProfile::xmlVersion($event)===$version,'Evento assinado valida em '.$version);
    $eventCalls=[];$events=new EventClient($environment,$certificate,function($method,$url)use(&$eventCalls){$eventCalls[]=[$method,$url];return ['status'=>503,'body'=>'offline'];},null,$version);
    expectFailure(fn()=>$events->submit($event),'Erro remoto do evento é preservado');
    expectFailure(fn()=>$events->find($note->accessKey(),'101101',1),'Consulta do evento usa contrato fixado');
    assertion(count($eventCalls)===2 && str_starts_with($eventCalls[0][1],$base.'/') && str_starts_with($eventCalls[1][1],$base.'/'),'Envio e recuperação do evento na API '.$version);
}
$historical=$original;$historical['environment']='2';$historical['layout_version']='1.01';
$historicalXml=XmlSigner::sign($builder->build($historical,'1','1'),$certificate);
$old=new ServiceMemoryModel($historical,$pfx,'only-in-memory');
$old->doc=array_replace($old->doc,['status'=>'uncertain','attempts'=>1,'dps_id'=>DpsBuilder::identifier($historical['provider'],'1','1'),
    'dps_series'=>'1','dps_number'=>'1','request_enc'=>$old->crypto()->encrypt($historicalXml)]);
$historicalCalls=[];$oldService=new Service($old,function($env,$cert,$v)use(&$historicalCalls){return new ApiClient($env,$cert,function($method,$url)use(&$historicalCalls){
    $historicalCalls[]=[$method,$url];if($method==='POST'){return ['status'=>400,'body'=>json_encode(['erros'=>[['codigo'=>'E0001','descricao'=>'Leiaute rejeitado pelo servidor de teste']]])];}return ['status'=>404,'body'=>json_encode(['tipoAmbiente'=>2,'erro'=>['codigo'=>'E2404','descricao'=>'Não foi gerada uma NFS-e com o identificador de DPS informado']])];
},null,$v);});
$historicalError=expectFailure(fn()=>$oldService->retrySame(1),'Homologação histórica 1.01 não recebe conversão silenciosa');
assertion(count(array_filter($historicalCalls,fn($r)=>$r[0]==='POST'))===1 && $historicalCalls[0][0]==='GET' && $historicalCalls[1][0]==='POST' && $old->doc['attempts']===2
    && $old->crypto()->decrypt($old->doc['request_enc'])===$historicalXml,'Leiaute histórico é enviado sem conversão; resposta do servidor é preservada: '.count($historicalCalls).'/'.$old->doc['attempts'].'/'.$historicalError->getMessage());
echo "OK: integração 1.01/1.02, XML, assinatura, XSD, rotas e reenvios preservados.\n";
