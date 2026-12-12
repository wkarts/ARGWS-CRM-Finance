<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); try { require __DIR__.'/national_service_test.php'; } finally { ob_end_clean(); }
use NfseNacional\{NationalRepository,NationalService,DistributionClient,FiscalEvent,ApiException,OperationalLog};
$checks=0; $db=new NationalFixtureDatabase();$m=new NationalFixtureModel($db,$nationalTaxId,nationalPfx($nationalTaxId));$repo=new NationalRepository($m);
$items=[];$logs=[];$calls=0;
$service=new NationalService($m, function($env,$cert)use(&$items,&$logs,&$calls){return new DistributionClient($env,$cert,function()use(&$items,&$calls){++$calls;
    $envelope=['TipoAmbiente'=>'HOMOLOGACAO','StatusProcessamento'=>'DOCUMENTOS_LOCALIZADOS','TipoConsulta'=>'InscricaoCertificado','Erros'=>[],'Alertas'=>[],'LoteDFe'=>[]];
    foreach($items as $item){$envelope['LoteDFe'][]=['NSU'=>$item['nsu'],'TipoDocumento'=>$item['type']==='event'?'EVENTO':'NFSE','ChaveAcesso'=>$item['access_key'],'ArquivoXml'=>base64_encode(gzencode($item['xml']))];}
    return ['status'=>200,'body'=>json_encode($envelope),'headers'=>[]];
},function($e)use(&$logs){$logs[]=OperationalLog::sanitize($e);});});
$first=nationalNote(1,$nationalTaxId,'52998224725');$items=[$first];$service->sync('2');
$stateTable=db_prefix().'nfse_nacional_national_sync';$db->tables[$stateTable][0]['last_nsu']='24400';
$items=[];for($i=24401;$i<=24450;$i++){$items[]=nationalNote($i,$nationalTaxId,'52998224725');}
$event=nationalEvent($first['access_key'],24440,'305102');
$event['xml']=str_replace(['versao="1.01"','nDFSe','305102001','<nSeqEvento>1</nSeqEvento>','</chNFSe>','305102"'],
 ['versao="1.00"','nDFe','305102007','<nSeqEvento>002</nSeqEvento>','</chNFSe><nPedRegEvento>7</nPedRegEvento>','305102007"'],$event['xml']);
$parsed=FiscalEvent::fromXml($event['xml'],$event['access_key'],'2');
nationalCheck($parsed['sequence']===2&&$parsed['request_number']===7&&!$parsed['cancellation'],'sequência e pedido históricos são distintos e não cancelam indevidamente');
$items[39]=$event;$result=$service->sync('2');
nationalCheck($repo->state('2')['last_nsu']==='24450'&&$result['events']===1,'HTTP200 com evento histórico confere e confirma lote completo');
nationalCheck($repo->xml(1)===$first['xml']&&$repo->document(1)['status']==='authorized','nota existente e sua situação preservadas');
$eventRows=$db->tables[db_prefix().'nfse_nacional_national_events'];
nationalCheck($m->crypto()->decrypt($eventRows[0]['xml_enc'])===$event['xml'],'evento original arquivado sem reescrita');
$before=$db->tables[db_prefix().'nfse_nacional_national_documents'];$beforeEvents=$eventRows;
$bad=$event;$bad['nsu']='24452';$bad['xml']=str_replace('<nPedRegEvento>7</nPedRegEvento>','<nPedRegEvento>8</nPedRegEvento>',$bad['xml']);
$items=[nationalNote(24451,$nationalTaxId,'52998224725'),$bad];
try{$service->sync('2');throw new LogicException('Evento divergente aceito');}catch(ApiException $e){nationalCheck($e->httpStatus()===200&&$e->errors()[0]['code']==='SYNC_EVENT_IDENTITY','diagnóstico específico da validação após HTTP200');}
nationalCheck($repo->state('2')['last_nsu']==='24450'&&$db->tables[db_prefix().'nfse_nacional_national_documents']===$before&&$db->tables[db_prefix().'nfse_nacional_national_events']===$beforeEvents,'falha não grava lote parcial, não pula NSU nem perde notas/eventos');
$last=end($logs);nationalCheck($last['event_sequence']==='002'&&$last['event_request_number']==='8'&&$last['event_id_suffix']==='007'&&$last['distribution_nsu']==='24452'&&$last['batch_item_index']===2,'diagnóstico numérico suficiente sem XML ou dados pessoais');
nationalCheck(OperationalLog::sanitize(['event_sequence'=>'PRIVATE','event_request_number'=>'PRIVATE','event_id_suffix'=>str_repeat('1',50)])===[],'diagnóstico não expõe conteúdo arbitrário');
foreach(['<nPedRegEvento>0</nPedRegEvento>','<nPedRegEvento>7</nPedRegEvento><nPedRegEvento>7</nPedRegEvento>','<nPedRegEvento xmlns="urn:other">7</nPedRegEvento>'] as $number){
 $broken=str_replace('<nPedRegEvento>7</nPedRegEvento>',$number,$event['xml']);nationalReject(fn()=>FiscalEvent::fromXml($broken,$event['access_key'],'2'),'número obrigatório válido, único e namespace correto');
}
echo "OK: $checks verificações; lote HTTP200 histórico, identificação de pedido/evento, acervo e NSU preservados.\n";
