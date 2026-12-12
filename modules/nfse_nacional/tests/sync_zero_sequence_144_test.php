<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); try { require __DIR__.'/national_service_test.php'; } finally { ob_end_clean(); }
use NfseNacional\{ApiException,ApiClient,Certificate,DistributionClient,EventClient,FiscalEvent,NationalRepository,NationalService,OperationalLog,MonthlyPackage};
$checks=0;

function historicalZeroCancellation(string $key, int $nsu, string $env): array
{
    $event=nationalEvent($key,$nsu,'101101',$env);
    $event['xml']=str_replace(['versao="1.01"','<nSeqEvento>1</nSeqEvento>','nDFSe','</chNFSe>','101101"'],
        ['versao="1.00"','<nSeqEvento>0</nSeqEvento>','nDFe','</chNFSe><nPedRegEvento>1</nPedRegEvento>','101101001"'],$event['xml']);
    return $event;
}

foreach(['1','2'] as $environment) {
    $nationalPrefix='zero_event_'.$environment.'_';
    $pfx=nationalPfx($nationalTaxId);$db=new NationalFixtureDatabase();$m=new NationalFixtureModel($db,$nationalTaxId,$pfx);$repo=new NationalRepository($m);
    $items=[];$observed=[];$requested=[];
    $service=new NationalService($m,function($env,$certificate)use(&$items,&$observed,&$requested){
        return new DistributionClient($env,$certificate,function($method,$url)use(&$items,&$requested,$env){
            $requested[]=[$method,$url];$lot=[];
            foreach($items as $item){$lot[]=['NSU'=>$item['nsu'],'TipoDocumento'=>$item['type']==='event'?'EVENTO':'NFSE','ChaveAcesso'=>$item['access_key'],'ArquivoXml'=>base64_encode(gzencode($item['xml']))];}
            return ['status'=>200,'headers'=>[],'body'=>json_encode(['TipoAmbiente'=>$env==='1'?'PRODUCAO':'HOMOLOGACAO','TipoConsulta'=>'InscricaoCertificado','StatusProcessamento'=>'DOCUMENTOS_LOCALIZADOS','Erros'=>[],'Alertas'=>[],'LoteDFe'=>$lot])];
        },function($entry)use(&$observed){$observed[]=OperationalLog::sanitize($entry);});
    });
    $original=nationalNote(1,$nationalTaxId,'52998224725',$environment);$items=[$original];$service->sync($environment);
    $stateTable=db_prefix().'nfse_nacional_national_sync';$notesTable=db_prefix().'nfse_nacional_national_documents';$eventsTable=db_prefix().'nfse_nacional_national_events';
    // Simulate the already-confirmed production cursor; the application never resets it.
    $db->tables[$stateTable][0]['last_nsu']='24400';$before=$db->tables[$notesTable];
    $event=historicalZeroCancellation($original['access_key'],24440,$environment);
    $parsed=FiscalEvent::fromXml($event['xml'],$original['access_key'],$environment);
    nationalCheck($parsed['sequence']===0&&$parsed['request_number']===1&&$parsed['cancellation']===true,'reproduz sequência 0, pedido 1, EVT001 e cancelamento do diagnóstico');
    nationalCheck($parsed['xml']===$event['xml']&&$parsed['legacy_zero_sequence']===true,'valor e XML original preservados com compatibilidade explícita');
    nationalCheck(FiscalEvent::matchesSequence($parsed,1)&&!FiscalEvent::matchesSequence($parsed,0)&&!FiscalEvent::matchesSequence($parsed,2),'consulta correlaciona somente o pedido único confirmado');
    $certificate=Certificate::fromPkcs12($pfx,'offline',$nationalTaxId);$queryCalls=[];
    $eventReply=['status'=>200,'body'=>json_encode(['tipoAmbiente'=>(int)$environment,'eventos'=>[['chaveAcesso'=>$original['access_key'],'tipoEvento'=>'101101','numeroPedidoRegistroEvento'=>1,'arquivoXml'=>base64_encode(gzencode($event['xml']))]]])];
    $api=new ApiClient($environment,$certificate,function($method,$url)use(&$queryCalls,$eventReply){
        $queryCalls[]=[$method,$url];return str_ends_with($url,'/eventos')?['status'=>405,'body'=>'']: $eventReply;
    });
    $queried=$api->getEvents($original['access_key']);
    nationalCheck(count($queried)===1&&$queried[0]['sequence']===0&&$queried[0]['xml']===$event['xml'],'consulta tipada correlaciona o pedido 1 sem inventar sequência no XML');
    nationalCheck(count($queryCalls)===2&&array_column($queryCalls,0)===['GET','GET'],'recuperação faz somente leitura, sem novo cancelamento');
    $client=new EventClient($environment,$certificate,fn()=>$eventReply);
    nationalCheck($client->find($original['access_key'],'101101',1)['xml']===$event['xml'],'consulta individual reutiliza a mesma compatibilidade');
    nationalReject(fn()=>$client->find($original['access_key'],'101101',2),'consulta de outro número não aceita o evento legado');
    $items=[];for($n=24401;$n<=24450;$n++){$items[]=nationalNote($n,$nationalTaxId,'52998224725',$environment);}$items[39]=$event;
    $valid=$items;
    $items[49]=historicalZeroCancellation($original['access_key'],24450,$environment);
    $items[49]['xml']=str_replace('<nPedRegEvento>1</nPedRegEvento>','<nPedRegEvento>2</nPedRegEvento>',$items[49]['xml']);
    try{$service->sync($environment);throw new LogicException('Lote inválido aceito');}
    catch(ApiException $e){nationalCheck($e->httpStatus()===200&&$e->errors()[0]['code']==='SYNC_EVENT_IDENTITY','divergência real após o item compatível continua rejeitada');}
    nationalCheck($repo->state($environment)['last_nsu']==='24400'&&$db->tables[$notesTable]===$before&&empty($db->tables[$eventsTable]),'falha após item 40 preserva cursor e lote integral, sem aplicar cancelamento parcial');
    $last=end($observed);nationalCheck($last['batch_item_index']===50&&$last['distribution_nsu']==='24450','diagnóstico aponta a divergência real posterior');
    $items=$valid;$db->failWriteAfter=12;
    nationalReject(fn()=>$service->sync($environment),'falha de persistência provoca rollback após conferência completa');
    nationalCheck($repo->state($environment)['last_nsu']==='24400'&&$db->tables[$notesTable]===$before&&empty($db->tables[$eventsTable]),'falha de banco preserva NSU e situação anterior');
    $result=$service->sync($environment);
    nationalCheck($result['processed']===50&&$result['events']===1&&$repo->state($environment)['last_nsu']==='24450','retomada aceita os 50 itens e só então confirma o novo cursor');
    nationalCheck($repo->xml(1)===$original['xml']&&$repo->document(1)['status']==='cancelled','nota original mantida com cancelamento efetivamente aplicado');
    $stored=$db->tables[$eventsTable][0];
    nationalCheck(count($db->tables[$notesTable])===50&&count($db->tables[$eventsTable])===1,'nenhuma nota ou evento do lote é omitido');
    nationalCheck($m->crypto()->decrypt($stored['xml_enc'])===$event['xml']&&$stored['xml_hash']===hash('sha256',$event['xml']),'evento arquivado byte a byte, com hash original');
    nationalCheck((end($observed)['legacy_zero_sequence_events']??0)===1,'consulta registra uso da compatibilidade sem expor XML');
    nationalCheck(str_starts_with($service->pdf(1),'%PDF-'),'DANFSe da nota cancelada continua disponível após sincronizar');
    $package=new MonthlyPackage($m);$filters=['environment'=>$environment,'month'=>'2026-11','direction'=>'both','format'=>'both','report_type'=>'synthetic'];
    $doc=$package->snapshot($repo->document(1),'national',$filters);$zip=$package->buildSnapshot($filters,[$doc]);
    $tmp=tempnam(sys_get_temp_dir(),'nfse_zero_');file_put_contents($tmp,$zip['bytes']);$archive=new ZipArchive();
    try{nationalCheck($archive->open($tmp)===true,'pacote do cancelamento histórico é um ZIP íntegro');$foundXml=false;$foundEvent=false;$pdfs=0;
        for($i=0;$i<$archive->numFiles;$i++){$bytes=$archive->getFromIndex($i);$foundXml=$foundXml||$bytes===$original['xml'];$foundEvent=$foundEvent||$bytes===$event['xml'];if(str_starts_with($bytes,'%PDF-')){++$pdfs;}}
        nationalCheck($foundXml&&$foundEvent&&$pdfs>=2,'pacote mantém XML, evento, DANFSe e relatório depois da correção');
    }finally{$archive->close();unlink($tmp);}
    $count=count($db->tables[$notesTable]);$items=[$event];$items[0]['nsu']='24451';$service->sync($environment);
    nationalCheck(count($db->tables[$eventsTable])===1&&count($db->tables[$notesTable])===$count&&$repo->state($environment)['last_nsu']==='24451','reapresentação do evento não duplica nem perde documentos');

    $raw=$event['xml'];
    foreach([
        str_replace('<nPedRegEvento>1</nPedRegEvento>','',$raw),
        str_replace('<nPedRegEvento>1</nPedRegEvento>','<nPedRegEvento>0</nPedRegEvento>',$raw),
        str_replace(['101101001','<nPedRegEvento>1</nPedRegEvento>'],['101101002','<nPedRegEvento>2</nPedRegEvento>'],$raw),
        str_replace('101101001"','101101000"',$raw),
        str_replace('<nPedRegEvento>1</nPedRegEvento>','<nPedRegEvento>1</nPedRegEvento><nPedRegEvento>1</nPedRegEvento>',$raw),
        str_replace('<nPedRegEvento>1</nPedRegEvento>','<nPedRegEvento xmlns="urn:foreign">1</nPedRegEvento>',$raw),
        str_replace('PRE'.$original['access_key'].'101101001','PRE'.$original['access_key'].'101101002',$raw),
        str_replace('101101','305102',$raw),
        str_replace('<nSeqEvento>0</nSeqEvento>','<nSeqEvento>-1</nSeqEvento>',$raw),
        str_replace('<nSeqEvento>0</nSeqEvento>','<nSeqEvento>1000</nSeqEvento>',$raw),
        str_replace('<nSeqEvento>0</nSeqEvento>','<nSeqEvento>2</nSeqEvento>',$raw),
        preg_replace('/<Signature xmlns=.*?<\/Signature>/s','',$raw),
    ] as $broken){nationalReject(fn()=>FiscalEvent::fromXml($broken,$original['access_key'],$environment),'não relaxa campos, número único, identidade, tipo ou estrutura do evento');}
    nationalReject(fn()=>FiscalEvent::fromXml($raw,$original['access_key'],$environment==='1'?'2':'1'),'evento de outro ambiente rejeitado');
    foreach(['00','000'] as $zero){$parsed=FiscalEvent::fromXml(str_replace('<nSeqEvento>0</nSeqEvento>','<nSeqEvento>'.$zero.'</nSeqEvento>',$raw),$original['access_key'],$environment);nationalCheck($parsed['sequence']===0&&$parsed['cancellation'],'zero histórico com até três posições preservado');}
    foreach(['105102','105104','305101'] as $type){$parsed=FiscalEvent::fromXml(str_replace('101101',$type,$raw),$original['access_key'],$environment);nationalCheck($parsed['sequence']===0&&$parsed['cancellation'],'cancelamento histórico do mesmo contrato: '.$type);}
}
echo "OK: $checks verificações; reprodução do NSU 24440, sequência zero histórica, lote integral, rollback, retomada, evento/XML originais, DANFSe e pacote.\n";
