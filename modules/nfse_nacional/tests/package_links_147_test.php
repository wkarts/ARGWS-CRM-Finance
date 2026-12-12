<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ini_set('memory_limit', '384M');
ob_start(); try { require __DIR__ . '/monthly_package_test.php'; } finally { ob_end_clean(); }
require __DIR__ . '/fixtures/PackageContext.php';
use NfseNacional\{PackageQueue,PackageLinks,PackageFiles,PackageDownload,MonthlyDelivery,MonthlyPackage,NfseDocument,Config,MonthlyAutomation,MonthlySchedule};
$checks = 0;
$root147 = sys_get_temp_dir() . '/nfse-links-147-' . bin2hex(random_bytes(6)); mkdir($root147, 0700);
define('FCPATH', $root147 . '/');
function site_url($route) { return 'https://crm.example.invalid/empresa147/' . $route; }
function finish147(PackageQueue $q, string $id): array { for ($i=0; $i<30; ++$i) { $r=$q->process($id); if (!in_array($r['status'], ['national','local','building','sending'], true)) { return $r; } } throw new RuntimeException('Package did not finish'); }
function model147(int $count, string $environment='2'): PackageTestModel {
    $db = new PackageTestDb(); $m = new PackageTestModel($db); $m->configuration['package_delivery']='link'; $m->configuration['package_link_days']='60';
    $m->configuration['environment']=$environment; $m->configuration['accounting_recipients']=[['id'=>'1111111111111111','name'=>'Contabilidade','email'=>'conta@example.invalid']];
    $table=db_prefix().'nfse_nacional_national_documents'; $db->inner->tables[$m->table('documents')]=[];
    $db->inner->tables[db_prefix().'staff']=[['staffid'=>7,'active'=>1,'admin'=>1]];
    $db->inner->tables[db_prefix().'nfse_nacional_national_sync']=[['last_nsu'=>'24400','issuer_tax_id'=>$GLOBALS['nationalTaxId'],'environment'=>$environment]];
    for ($i=1;$i<=$count;++$i) {
        $n=nationalNote($i,$GLOBALS['nationalTaxId'],'52998224725',$environment);$note=new NfseDocument($n['xml']);
        $db->inner->tables[$table][]=['id'=>$i,'issuer_tax_id'=>$GLOBALS['nationalTaxId'],'environment'=>$environment,'direction'=>'issued','access_key'=>$n['access_key'],
            'dps_id'=>$note->dpsId(),'nfse_number'=>(string)$i,'competence'=>'2026-11-10','issued_at'=>'2026-12-01 00:01:00','status'=>'authorized',
            'xml_enc'=>$m->crypto()->encrypt($n['xml']),'xml_hash'=>hash('sha256',$n['xml']),'fiscal_meta_json'=>'{}','cancellation_event_enc'=>null];
    }
    return $m;
}
function remove147(string $path): void { if (!is_dir($path)) { return; } foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $file) { $file->isDir()&&!$file->isLink()?rmdir($file->getPathname()):unlink($file->getPathname()); } rmdir($path); }
try {
    nationalCheck(Config::defaults()['package_delivery']==='link' && Config::defaults()['package_link_days']==='30','novos pacotes usam link por 30 dias');
    foreach (['0','366','-1','1.5','abc',[]] as $bad) { nationalReject(fn()=>PackageLinks::days($bad),'retenção inválida é rejeitada'); }
    nationalCheck(PackageLinks::days('60')===60 && PackageLinks::days('365')===365,'retenção manual 60/365 dias');
    $m=model147(36);$calls=0;$rendered=0;
    $pdf=new MonthlyPackage($m,null,function()use(&$rendered){++$rendered;return "%PDF-1.4\n" . random_bytes(1048576);});
    $mail=new MonthlyDelivery($m,fn()=>throw new RuntimeException('Não anexar ZIP no modo link'),function($emails,$link,$month,$env,$count)use(&$calls,&$sentLink){++$calls;$sentLink=$link;nationalCheck($count===36&&$env==='2'&&$month==='2026-11','e-mail contém seleção completa');});
    $q=new PackageQueue($m,$pdf,$mail);$filters=['month'=>'2026-11','environment'=>'2','direction'=>'issued','format'=>'both','report_type'=>'analytical'];
    $archive=$m->db->inner->tables[db_prefix().'nfse_nacional_national_documents'];$nsu=$m->db->inner->tables[db_prefix().'nfse_nacional_national_sync'];
    $p=$q->enqueueSend($filters,['1111111111111111']);$id=$p['id'];nationalCheck($calls===0,'envio aguarda preparação integral');
    $p=finish147($q,$id);nationalCheck($p['status']==='sent'&&$calls===1,'um único e-mail para todas as partes: '.json_encode($p));
    nationalCheck($rendered===36&&$p['rendered']===36,'cada DANFSe gerado uma vez');
    nationalCheck(count($p['parts'])===2&&$p['parts'][0]['byte_size']>5242880,'partes por link não limitadas a anexos de 5 MB');
    nationalCheck(empty($m->db->inner->tables[db_prefix().'nfse_nacional_package_chunks'])&&empty($m->db->inner->tables[db_prefix().'nfse_nacional_package_renders']),'ZIP/PDF temporários não são gravados como blobs no banco');
    $token=basename(parse_url($sentLink['url'],PHP_URL_PATH));$links=new PackageLinks($m);$manifest=$links->resolve($token);
    nationalCheck($manifest['documents']===36&&count($manifest['parts'])===2,'link reúne todas as partes');
    nationalCheck(abs(strtotime($sentLink['expires_at'].' UTC')-time()-60*86400)<10,'validade de 60 dias a partir da disponibilização');
    // Finance exposes a single archive even when encrypted storage spans multiple ZIPs.
    $whole = $q->downloadComplete($id);
    $path = $root147 . '/complete.zip';
    $handle = fopen($path, 'wb');
    foreach ($whole['chunks'] as $chunk) { fwrite($handle, $chunk); }
    fclose($handle);
    $digest = hash_file('sha256', $path);
    $history = $m->db->inner->tables[db_prefix().'nfse_nacional_accounting_deliveries'][0];
    nationalCheck($whole['size'] === filesize($path) && $whole['sha256'] === $digest
        && $history['package_sha256'] === $digest && $history['package_size'] === $whole['size'], 'histórico identifica o ZIP completo');
    $archiveZip = new ZipArchive();
    nationalCheck($archiveZip->open($path, ZipArchive::CHECKCONS) === true && $archiveZip->numFiles === 75, '36 XMLs, 36 DANFSe e três arquivos do fechamento');
    $csv = $archiveZip->getFromName('manifesto.csv');
    nationalCheck(substr_count($csv, "\r\n") === 37, 'manifesto único para todas as notas');
    foreach ($archive as $row) {
        $base = 'Emitidas/NFSe-' . $row['access_key'];
        nationalCheck(hash('sha256', $archiveZip->getFromName($base . '.xml')) === $row['xml_hash'], 'XML consolidado preservado');
        nationalCheck(str_starts_with($archiveZip->getFromName($base . '.pdf'), '%PDF'), 'DANFSe consolidado presente');
    }
    $reportPath = $root147 . '/complete.pdf';
    file_put_contents($reportPath, $archiveZip->getFromName('Fechamento_NFSe_2026-11.pdf'));
    $archiveZip->close();
    exec('pdftotext -layout ' . escapeshellarg($reportPath) . ' -', $lines, $exit);
    nationalCheck($exit === 0 && str_contains(implode("\n", $lines), '36 documentos únicos'), 'relatório consolidado dentro do ZIP');
    $report = $q->downloadComplete($id, true);
    nationalCheck(str_starts_with($report['bytes'], '%PDF') && $rendered === 36, 'PDF separado sem regenerar DANFSe');
    nationalCheck(file_get_contents($reportPath) === $report['bytes'], 'PDF separado idêntico ao fechamento consolidado do ZIP');
    $permissions=$nationalPermissions;$nationalPermissions=[];
    $resolved=$links->resolve($token);nationalCheck($resolved['job_id']===$id,'destinatário baixa sem login administrativo');
    $public = $links->downloadComplete($token);
    $hash = hash_init('sha256');
    foreach ($public['chunks'] as $chunk) { hash_update($hash, $chunk); }
    nationalCheck(hash_final($hash) === $digest && $public['filename'] === $whole['filename'], 'mesmo arquivo para o CRM e o destinatário');
    $split = json_decode((new PackageFiles($m, $id))->get('layout'), true)['segments'][0]['length'];
    $range = PackageDownload::selected($links->downloadComplete($token)['chunks'], $split - 12, $split + 12);
    nationalCheck(implode('', iterator_to_array($range)) === file_get_contents($path, false, null, $split - 12, 25),
        'retomada HTTP atravessa a fronteira dos blocos sem cabeçalhos intermediários');
    nationalReject(fn() => $q->downloadComplete($id), 'link não concede acesso administrativo');
    $found=[];$totalPdf=0;
    foreach($manifest['parts'] as $part){
        $payload=$links->download($token,(int)$part['part_number']);$bytes=implode('',iterator_to_array($payload['chunks']));
        nationalCheck(strlen($bytes)===$payload['size'],'download em fluxo preserva tamanho');$files=monthlyReadZip($bytes);
        nationalCheck(isset($files['manifesto.csv'],$files['Fechamento_NFSe_2026-11.pdf']),'cada ZIP inclui manifesto e fechamento');
        foreach($files as $name=>$value){if(preg_match('/NFSe-([0-9]{50})\.xml$/D',$name,$a)){nationalCheck(!isset($found[$a[1]]),'sem duplicidade de XML');$found[$a[1]]=hash('sha256',$value);}if(str_contains($name,'/NFSe-')&&str_ends_with($name,'.pdf')){++$totalPdf;}}
        unset($bytes,$files);
    }
    nationalCheck(count($found)===36&&$totalPdf===36,'todas as notas, XMLs e DANFSe incluídos');
    foreach($archive as $row){nationalCheck($found[$row['access_key']]===$row['xml_hash'],'hash do XML original preservado');}
    foreach(['',str_repeat('0',64),'../'.$token,$token.'x'] as $bad){nationalReject(fn()=>$links->resolve($bad),'token inválido não abre o pacote');}
    nationalReject(fn()=>$links->download($token,99),'parte fora da seleção não é acessível');
    $old=$nationalPrefix;$nationalPrefix='other_company_';nationalReject(fn()=>$links->resolve($token),'token não atravessa empresas');$nationalPrefix=$old;
    $nationalPermissions=$permissions;
    $q->send($id,['1111111111111111']);$q->process($id);nationalCheck($calls===1,'retomada não duplica SMTP');
    $jobs=db_prefix().'nfse_nacional_package_jobs';$m->db->inner->tables[$jobs][0]['status']='sending';$m->db->inner->tables[$jobs][0]['sent_count']=0;
    $p=$q->process($id);nationalCheck($calls===1&&$p['status']==='sent','retoma após SMTP aceito antes de confirmar job');
    nationalCheck($archive===$m->db->inner->tables[db_prefix().'nfse_nacional_national_documents']&&$nsu===$m->db->inner->tables[db_prefix().'nfse_nacional_national_sync'],'acervo e NSU não mudam');
    $store=new PackageFiles($m,$id);$meta=$store->metadata('part-1');$dir=FCPATH.'uploads/nfse_nacional/packages/'.nfse_nacional_scope().'/'.$id;
    $chunkPath=$dir.'/'.$meta['chunks'][0];$encrypted=file_get_contents($chunkPath);
    nationalCheck(!str_contains($encrypted,'PK'.chr(3).chr(4))&&!str_contains($encrypted,'%PDF'),'arquivos locais não expõem ZIP/PDF em texto claro');
    file_put_contents($chunkPath,'CORROMPIDO');nationalReject(fn()=>$links->download($token,1),'corrupção detectada antes dos cabeçalhos de download');nationalReject(fn()=>$links->downloadComplete($token),'arquivo parcial não pode ser baixado');file_put_contents($chunkPath,$encrypted);
    $tailPath = $dir . '/' . $store->metadata('closing')['chunks'][0];
    $tailBytes = file_get_contents($tailPath);
    file_put_contents($tailPath, 'CORROMPIDO');
    nationalReject(fn() => $links->downloadComplete($token), 'fechamento corrompido bloqueia download');
    nationalReject(fn() => $q->downloadComplete($id, true), 'fechamento corrompido bloqueia também o PDF separado');
    file_put_contents($tailPath, $tailBytes);
    $linkTable=db_prefix().'nfse_nacional_package_links';$expiry=$m->db->inner->tables[$linkTable][0]['expires_at'];
    $m->db->inner->tables[$linkTable][0]['expires_at']='2000-01-01 00:00:00';nationalReject(fn()=>$links->resolve($token),'expiração vale imediatamente sem depender do cron');
    $m->db->inner->tables[$linkTable][0]['expires_at']=$expiry;$m->db->inner->tables[$jobs][0]['expires_at']='2000-01-01 00:00:00';
    $history=$m->db->inner->tables[db_prefix().'nfse_nacional_accounting_deliveries'];$q->cron();
    nationalCheck(!is_dir($dir)&&empty($m->db->inner->tables[$linkTable]),'cron limpa temporários e links expirados');
    nationalCheck($archive===$m->db->inner->tables[db_prefix().'nfse_nacional_national_documents']&&$history===$m->db->inner->tables[db_prefix().'nfse_nacional_accounting_deliveries'],'limpeza mantém notas e histórico de envio');
    // An explicitly rebuilt expired package may be sent with a new valid URL.
    $new=$q->enqueueSend($filters,['1111111111111111']);$new=finish147($q,$new['id']);nationalCheck($new['status']==='sent'&&$calls===2,'novo pacote após expiração pode enviar um novo link');
    $m->db->inner->tables[$jobs][0]['expires_at']='2000-01-01 00:00:00';$q->cron();

    // Both environments: full automatic closing, no Conferir documentos and no ADN calls.
    foreach(['1','2'] as $env){
        $auto=model147(2,$env);$cfg=MonthlySchedule::defaults();$cfg=array_replace($cfg,['enabled'=>'1','sync_before'=>'0','staff_id'=>'7','recipient_ids'=>['1111111111111111'],'active_from'=>'2026-12','environment'=>$env]);$auto->configuration['monthly_closing']=$cfg;
        $sent=0;$d=new MonthlyDelivery($auto,fn()=>throw new RuntimeException('Unexpected attachment'),function($e,$l,$mo,$en,$count)use(&$sent,$env){nationalCheck($count===2&&$en===$env,'envio mensal automático completo');++$sent;});
        $automation=new MonthlyAutomation($auto,fn()=>$d);$at=new DateTimeImmutable('2026-12-01T12:00:00Z');
        for($i=0;$i<8;$i++){$automation->run($at);}
        nationalCheck($sent===1,'automação prepara XML, DANFSe e relatório e envia link sem interação');
        $auto->db->inner->tables[$jobs][0]['expires_at']='2000-01-01 00:00:00';(new PackageQueue($auto))->cron();
    }
    // Monthly delegation authorizes the package worker immediately; a second monthly tick is unnecessary.
    $auto=model147(3);$auto->configuration['monthly_closing']=array_replace(MonthlySchedule::defaults(),['enabled'=>'1','sync_before'=>'0','staff_id'=>'7','recipient_ids'=>['1111111111111111'],'active_from'=>'2026-12','environment'=>'2']);
    $sent=0;$d=new MonthlyDelivery($auto,null,function()use(&$sent){++$sent;});
    (new MonthlyAutomation($auto,fn()=>$d))->run(new DateTimeImmutable('2026-12-01T12:00:00Z'));
    (new PackageQueue($auto,null,$d))->cron();nationalCheck($sent===1,'cron conclui preparação e envio sem aguardar outra execução mensal');
    $auto->db->inner->tables[$jobs][0]['expires_at']='2000-01-01 00:00:00';(new PackageQueue($auto))->cron();
    // Unconfirmed link SMTP stays blocked and never blindly repeats.
    $uncertain=model147(1);$attempts=0;$d=new MonthlyDelivery($uncertain,null,function()use(&$attempts){++$attempts;throw new RuntimeException('Ambiguous SMTP');});
    $q=new PackageQueue($uncertain,null,$d);$p=$q->enqueueSend(array_replace($filters,['format'=>'xml']),['1111111111111111']);$p=finish147($q,$p['id']);
    nationalCheck($p['status']==='blocked'&&$attempts===1,'SMTP sem confirmação preserva arquivos e bloqueia repetição');$q->process($p['id']);nationalCheck($attempts===1,'retomada não repete SMTP incerto');
    $uncertain->db->inner->tables[$jobs][0]['expires_at']='2000-01-01 00:00:00';$q->cron();
    // Interrupted disk storage and binding checks are fail closed.
    $m=model147(1);$id=bin2hex(random_bytes(16));$files=new PackageFiles($m,$id);$files->put('pdf-1','%PDF-EXAMPLE');$files->put('pdf-2','%PDF-OTHER');
    $dir=FCPATH.'uploads/nfse_nacional/packages/'.nfse_nacional_scope().'/'.$id;
    $lease=$files->lease();nationalReject(fn()=>$files->remove(),'limpeza não interrompe download em andamento');fclose($lease);
    copy($dir.'/pdf-1.meta',$dir.'/pdf-2.meta');nationalReject(fn()=>$files->get('pdf-2'),'manifesto não pode ser trocado entre arquivos');
    nationalReject(fn()=>$files->put('../traversal','x'),'nome arbitrário não cria arquivos fora do diretório');$files->remove();
    foreach(['bytes=2-5','bytes=-3','bytes=7-'] as $range){[$start,$end]=PackageDownload::range($range,10);$out=implode('',iterator_to_array(PackageDownload::selected(['012','3456','789'],$start,$end)));nationalCheck($out===substr('0123456789',$start,$end-$start+1),'download parcial correto: '.$range);}
    foreach(['bytes=10-','bytes=4-2','bytes=0-1,3-4','bytes=-0'] as $range){nationalReject(fn()=>PackageDownload::range($range,10),'intervalo inválido não produz arquivo truncado');}
    echo "OK: {$checks} verificações de pacotes por link, isolamento, retenção, integridade, retomada, SMTP e automação mensal.\n";
} finally { remove147($root147); }
