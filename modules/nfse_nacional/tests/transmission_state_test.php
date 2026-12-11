<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); require __DIR__ . '/service_test.php'; ob_end_clean();
use NfseNacional\{Service,ApiClient,ApiException,ApiErrorCatalog,FiscalStatus,XmlSigner,DpsBuilder};
// Real service/serialization/signature with an offline transport, no fiscal network calls.
$m=new ServiceMemoryModel($draft,$pfx,'only-in-memory');$posts=0;$last='';
$s=new Service($m,static function($env,$cert)use(&$posts,&$last){return new ApiClient($env,$cert,static function($method,$url,$body)use(&$posts,&$last){
    if($method==='POST'){$posts++;$last=gzdecode(base64_decode(json_decode($body,true)['dpsXmlGZipB64']));return ['status'=>400,'body'=>json_encode(['erros'=>[['codigo'=>'E0008','descricao'=>'Data futura']]])];}
    return ['status'=>404,'body'=>json_encode(['tipoAmbiente'=>2,'erro'=>['codigo'=>'E2404','descricao'=>'Não foi gerada uma NFS-e com o identificador de DPS informado']])];
});});
$failure=expectFailure(fn()=>$s->transmit(1),'Rejeição fiscal inicial preservada'); 
assertion($m->doc['status']==='rejected'&&$posts===1,'Uma tentativa explícita resulta em um POST');
$before=$m->doc;$events=$m->events;
$s->saveDraft(1,[], $m->doc['draft_hash'],false);
assertion($m->doc===$before&&$m->events===$events,'Salvar sem alteração conserva rejeição, hash, XML, erro e histórico');
$s->reconcile(1);
assertion($m->doc['status']==='rejected'&&$m->doc['last_error']===$before['last_error'],'Ausência fiscal consultada não converte rejeição em incerteza');
assertion($s->submittedDps(1)===$last,'XML da tentativa permanece íntegro');
$meta=FiscalStatus::metadata($m->doc);
assertion(!empty($meta['dps_issued_at'])&&!empty($meta['server_time_at_submission']),'Horários da DPS e do servidor registrados');
assertion((bool)ApiErrorCatalog::suggestions([['code'=>'E0008']]),'E0008 tem orientação específica');
// Explicit edit archives the signed request, then key recovery uses the original content.
$originalResponse=authorizedResponse($last);
$s->saveDraft(1,['service'=>['description'=>'Descrição revisada explicitamente']],$m->doc['draft_hash'],false);
assertion($m->doc['status']==='draft'&&empty($m->doc['request_enc'])&&$s->submittedDps(1)===$last,'Revisão efetiva arquiva DPS original');
$reads=0;$recover=new Service($m,static function($env,$cert)use($originalResponse,&$reads){return new ApiClient($env,$cert,static function($method)use($originalResponse,&$reads){if($method!=='GET'){throw new RuntimeException('POST proibido');}$reads++;return ['status'=>200,'body'=>json_encode($originalResponse)];});});
$recovered=$recover->recoverByKey(1,$originalResponse['chaveAcesso']);
assertion($recovered['status']==='authorized'&&$reads===1,'Recuperação por chave utiliza DPS arquivada após revisão');
foreach ([null,''] as $envelope) {
    $cert=$recover->certificate();$response=$originalResponse;$response['idDps']=$envelope;
    $observation=[]; $api=new ApiClient('2',$cert,fn()=>['status'=>201,'body'=>json_encode($response)],static function($event)use(&$observation){$observation=$event;});
    assertion($api->submit($last)['chaveAcesso']===$originalResponse['chaveAcesso'],'ID opcional vazio aceita somente XML correspondente');
    $clean=\NfseNacional\OperationalLog::sanitize($observation);
    assertion(($clean['response_dps_id_state']??'')===($envelope===null?'null':'empty'),'Diagnóstico distingue ID nulo/vazio sem expor o identificador');
}
assertion(!ApiClient::matchesDpsEnvelope(['idDps'=>'DPSerrada'],'DPSesperada'),'ID diferente não vazio continua recusado');
assertion(!ApiClient::matchesDpsEnvelope(['idDps'=>[]],'DPSesperada'),'ID estruturado não é convertido nem aceito');
$xml=XmlSigner::loadSafe($last);$xp=new DOMXPath($xml);$xp->registerNamespace('n',DpsBuilder::NS);
assertion($xml->documentElement->getAttribute('versao')==='1.02'&&$xp->query('/n:DPS/n:infDPS/n:indDest')->length===1,'Produção restrita gera 1.02 com indDest no nível correto');
