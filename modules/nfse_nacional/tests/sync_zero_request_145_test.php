<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); try { require __DIR__ . '/national_service_test.php'; } finally { ob_end_clean(); }
use NfseNacional\{ApiException,Certificate,DistributionClient,EventClient,FiscalEvent,NationalRepository,NationalService,OperationalLog,MonthlyPackage};
$checks = 0;

function legacySubstitution145(string $key, int $nsu, string $env): array
{
    $item = nationalEvent($key, $nsu, '105102', $env);
    $item['xml'] = str_replace(['versao="1.01"','<nSeqEvento>1</nSeqEvento>','nDFSe','</chNFSe>','105102"'],
        ['versao="1.00"','<nSeqEvento>0</nSeqEvento>','nDFe','</chNFSe><nPedRegEvento>0</nPedRegEvento>','105102000"'], $item['xml']);
    return $item;
}

foreach (['1','2'] as $environment) {
    $nationalPrefix = 'zero_request_145_' . $environment . '_';
    $pfx = nationalPfx($nationalTaxId); $db = new NationalFixtureDatabase();
    $m = new NationalFixtureModel($db, $nationalTaxId, $pfx); $repo = new NationalRepository($m);
    $items = []; $observed = []; $calls = [];
    $service = new NationalService($m, function ($env, $certificate) use (&$items, &$observed, &$calls) {
        return new DistributionClient($env, $certificate, function ($method, $url) use (&$items, &$calls, $env) {
            $calls[] = [$method, $url]; $lot = [];
            foreach ($items as $item) { $lot[] = ['NSU'=>$item['nsu'], 'TipoDocumento'=>$item['type']==='event'?'EVENTO':'NFSE',
                'ChaveAcesso'=>$item['access_key'], 'ArquivoXml'=>base64_encode(gzencode($item['xml']))]; }
            return ['status'=>200,'headers'=>[],'body'=>json_encode(['TipoAmbiente'=>$env==='1'?'PRODUCAO':'HOMOLOGACAO',
                'TipoConsulta'=>'InscricaoCertificado','StatusProcessamento'=>'DOCUMENTOS_LOCALIZADOS','Erros'=>[],'Alertas'=>[],'LoteDFe'=>$lot])];
        }, function ($entry) use (&$observed) { $observed[] = OperationalLog::sanitize($entry); });
    });
    for ($n=1; $n<=50; ++$n) { $items[] = nationalNote($n, $nationalTaxId, '52998224725', $environment); }
    $original = $items[0]; $event = legacySubstitution145($original['access_key'],17,$environment); $items[16] = $event;
    $parsed = FiscalEvent::fromXml($event['xml'],$original['access_key'],$environment);
    nationalCheck($parsed['sequence']===0 && $parsed['request_number']===0 && $parsed['type']==='105102','reproduz os três campos numéricos do diagnóstico do NSU 17');
    nationalCheck($parsed['xml']===$event['xml'] && $parsed['legacy_zero_sequence'] && $parsed['legacy_zero_request'],'fonte e números zero preservados');
    nationalCheck(FiscalEvent::matchesSequence($parsed,1) && !FiscalEvent::matchesSequence($parsed,0) && !FiscalEvent::matchesSequence($parsed,2),'identidade EVT001 correlaciona apenas a ocorrência 1');
    foreach (['','000','001'] as $suffix) {
        $xml = str_replace('PRE'.$original['access_key'].'105102000','PRE'.$original['access_key'].'105102'.$suffix,$event['xml']);
        nationalCheck(FiscalEvent::fromXml($xml,$original['access_key'],$environment)['xml']===$xml,'PRE conserva chave/tipo e identidade histórica '.$suffix);
    }
    $stateTable=db_prefix().'nfse_nacional_national_sync'; $notesTable=db_prefix().'nfse_nacional_national_documents'; $eventsTable=db_prefix().'nfse_nacional_national_events';
    $valid=$items; $items[49]=legacySubstitution145($original['access_key'],50,$environment);
    $items[49]['xml']=str_replace('<nPedRegEvento>0</nPedRegEvento>','<nPedRegEvento>2</nPedRegEvento>',$items[49]['xml']);
    for ($attempt=0;$attempt<2;++$attempt) {
        try { $service->sync($environment); throw new LogicException('Lote divergente aceito'); }
        catch (ApiException $error) { nationalCheck($error->httpStatus()===200 && $error->errors()[0]['code']==='SYNC_EVENT_IDENTITY','divergência real continua interrompendo o lote'); }
        nationalCheck($repo->state($environment)['last_nsu']==='0' && empty($db->tables[$notesTable]) && empty($db->tables[$eventsTable]),'falha não confirma NSU nem grava lote parcial');
    }
    nationalCheck(end($observed)['batch_item_index']===50,'item histórico 17 é aceito antes da divergência real no item 50');
    $items=$valid; $db->failWriteAfter=12;
    nationalReject(fn()=>$service->sync($environment),'erro de banco provoca rollback');
    nationalCheck($repo->state($environment)['last_nsu']==='0' && empty($db->tables[$notesTable]) && empty($db->tables[$eventsTable]),'rollback preserva cursor e acervo');
    $result=$service->sync($environment);
    nationalCheck($result['processed']===50 && $result['events']===1 && $repo->state($environment)['last_nsu']==='50','primeiro lote completo avança de zero a 50, incluindo NSU 17');
    nationalCheck(count($db->tables[$notesTable])===49 && count($db->tables[$eventsTable])===1,'49 notas e 1 evento, sem descarte de itens');
    nationalCheck($repo->xml(1)===$original['xml'] && $repo->document(1)['status']==='cancelled','nota substituída preserva XML e recebe cancelamento');
    $stored=$db->tables[$eventsTable][0];
    nationalCheck($m->crypto()->decrypt($stored['xml_enc'])===$event['xml'] && $stored['xml_hash']===hash('sha256',$event['xml']),'evento persistido sem reescrever os números zero');
    nationalCheck((end($observed)['legacy_zero_sequence_events']??0)===1,'compatibilidade registrada sem expor documento');
    nationalCheck(array_unique(array_column($calls,0))===['GET'],'sincronização só consulta, sem emissão ou novo cancelamento');
    $certificate=Certificate::fromPkcs12($pfx,'offline',$nationalTaxId);
    $reply=['status'=>200,'body'=>json_encode(['tipoAmbiente'=>(int)$environment,'eventos'=>[['chaveAcesso'=>$original['access_key'],'tipoEvento'=>'105102','numeroPedidoRegistroEvento'=>0,'arquivoXml'=>base64_encode(gzencode($event['xml']))]]])];
    $client=new EventClient($environment,$certificate,fn()=>$reply);
    nationalCheck($client->find($original['access_key'],'105102',1)['xml']===$event['xml'],'consulta individual preserva evento zero');
    nationalReject(fn()=>$client->find($original['access_key'],'105102',2),'outra ocorrência não é confundida');
    nationalCheck(str_starts_with($service->pdf(1),'%PDF-'),'DANFSe continua disponível');
    $package=new MonthlyPackage($m); $filters=['environment'=>$environment,'month'=>'2026-11','direction'=>'both','format'=>'both','report_type'=>'synthetic'];
    $snapshot=$package->snapshot($repo->document(1),'national',$filters); $zip=$package->buildSnapshot($filters,[$snapshot]);
    $tmp=tempnam(sys_get_temp_dir(),'nfse_145_'); file_put_contents($tmp,$zip['bytes']); $archive=new ZipArchive();
    try { nationalCheck($archive->open($tmp)===true,'pacote íntegro'); $xmlFound=false;$eventFound=false;$pdfs=0;
        for($i=0;$i<$archive->numFiles;++$i){$bytes=$archive->getFromIndex($i);$xmlFound=$xmlFound||$bytes===$original['xml'];$eventFound=$eventFound||$bytes===$event['xml'];if(str_starts_with($bytes,'%PDF-')){++$pdfs;}}
        nationalCheck($xmlFound&&$eventFound&&$pdfs>=2,'XML original, evento, DANFSe e relatório compõem o pacote local');
    } finally { $archive->close(); unlink($tmp); }
    $items=[$event];$items[0]['nsu']='51';$service->sync($environment);
    nationalCheck(count($db->tables[$eventsTable])===1 && count($db->tables[$notesTable])===49 && $repo->state($environment)['last_nsu']==='51','retomada idempotente, sem duplicar evento ou perder notas');
    $raw=$event['xml'];
    foreach([
        str_replace('<nPedRegEvento>0</nPedRegEvento>','',$raw),
        str_replace('<nPedRegEvento>0</nPedRegEvento>','<nPedRegEvento>2</nPedRegEvento>',$raw),
        str_replace('<nSeqEvento>0</nSeqEvento>','<nSeqEvento>1</nSeqEvento>',$raw),
        str_replace('105102001"','105102000"',$raw),
        str_replace('105102001"','105102002"',$raw),
        str_replace('PRE'.$original['access_key'].'105102000','PRE'.$original['access_key'].'105102002',$raw),
        str_replace('<nPedRegEvento>0</nPedRegEvento>','<nPedRegEvento>0</nPedRegEvento><nPedRegEvento>0</nPedRegEvento>',$raw),
        str_replace('<nPedRegEvento>0</nPedRegEvento>','<nPedRegEvento xmlns="urn:foreign">0</nPedRegEvento>',$raw),
        str_replace('<nPedRegEvento>0</nPedRegEvento>','<nPedRegEvento>0000</nPedRegEvento>',$raw),
        str_replace('<nSeqEvento>0</nSeqEvento>','<nSeqEvento>-1</nSeqEvento>',$raw),
        str_replace('105102','101101',$raw),
        str_replace('105102','305102',$raw),
        preg_replace('/<Signature xmlns=.*?<\/Signature>/s','',$raw),
    ] as $broken){nationalReject(fn()=>FiscalEvent::fromXml($broken,$original['access_key'],$environment),'identidade divergente, campo ausente/duplicado ou outro evento continuam recusados');}
    nationalReject(fn()=>FiscalEvent::fromXml($raw,$original['access_key'],$environment==='1'?'2':'1'),'ambiente divergente');
    nationalReject(fn()=>FiscalEvent::fromXml($raw,str_repeat('1',50),$environment),'chave divergente');
    foreach(['00','000'] as $zero){$xml=str_replace(['<nSeqEvento>0</nSeqEvento>','<nPedRegEvento>0</nPedRegEvento>'],['<nSeqEvento>'.$zero.'</nSeqEvento>','<nPedRegEvento>'.$zero.'</nPedRegEvento>'],$raw);nationalCheck(FiscalEvent::fromXml($xml,$original['access_key'],$environment)['xml']===$xml,'representação histórica zero até três posições mantida');}
}
echo "OK: $checks verificações; NSU 17, substituição 105102, sequência/pedido zero, primeiro lote completo, rollback, retomada e pacote local.\n";
