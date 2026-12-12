<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){exit;}
ob_start();try{require __DIR__.'/package_queue_test.php';}finally{ob_end_clean();}
use NfseNacional\{PackageQueue,MonthlyPackage,MonthlyDelivery,NationalRepository,NfseDocument,Danfe,Config};
$checks=0;$db142=new PackageTestDb();$m142=new PackageTestModel($db142);$m142->configuration=$model->configuration;
$nationalPermissions['accounting_send']=true;$nationalPermissions['report_export']=true;$nationalPermissions['report_package']=true;$nationalPermissions['national_view']=true;$nationalPermissions['view']=true;
$nationalOptions['smtp_email']='remetente@example.invalid';
$archive142=db_prefix().'nfse_nacional_national_documents';$db142->inner->tables[$m142->table('documents')]=[];
$sync142=db_prefix().'nfse_nacional_national_sync';$db142->inner->tables[$sync142]=[['issuer_tax_id'=>$nationalTaxId,'environment'=>'2','last_nsu'=>'24400']];
for($i=1;$i<=1101;++$i){$item=nationalNote($i,$nationalTaxId,'52998224725');$note=new NfseDocument($item['xml']);
 $db142->inner->tables[$archive142][]=['id'=>$i,'issuer_tax_id'=>$nationalTaxId,'environment'=>'2','direction'=>'issued','access_key'=>$item['access_key'],'dps_id'=>$note->dpsId(),'nfse_number'=>(string)$i,
 'competence'=>'2026-11-10','issued_at'=>'2026-12-01 00:01:00','status'=>'authorized','xml_enc'=>$m142->crypto()->encrypt($item['xml']),'xml_hash'=>hash('sha256',$item['xml']),'fiscal_meta_json'=>'{}','cancellation_event_enc'=>null];}
$filters142=['environment'=>'2','month'=>'2026-11','direction'=>'issued','format'=>'xml','report_type'=>'analytical'];$sent142=[];
$delivery142=new MonthlyDelivery($m142,function($emails,$zip,$filename)use(&$sent142){$sent142[]=[$emails,$zip,$filename];});$q142=new PackageQueue($m142,null,$delivery142);
$before142=packageArchiveHash($db142->inner->tables[$archive142]);$job=$q142->enqueueSend($filters142,['1111111111111111']);
nationalCheck($job['status']==='national'&&$job['email_requested']&&$sent142===[],'clique único autoriza montagem local e envio, sem SMTP prematuro');
$job=packageComplete($q142,$job['id']);
nationalCheck($job['status']==='sent'&&$job['documents']===1101&&count($job['parts'])===1&&count($sent142)===1,'mais de mil XMLs em um único pacote e e-mail quando cabem no tamanho');
$z=monthlyReadZip($sent142[0][1]);nationalCheck(count(array_filter(array_keys($z),fn($k)=>str_ends_with($k,'.xml')))===1101,'todas as notas, sem truncamento');
nationalCheck(isset($z['LEIA-ME.txt'])&&str_contains($z['manifesto.csv'],'SHA-256 XML original')&&str_contains($z['manifesto.csv'],$item['access_key']),'guia de conteúdo e manifesto de integridade');
$q142->enqueueSend($filters142,['1111111111111111']);$q142->process($job['id']);nationalCheck(count($sent142)===1,'retomada não duplica e-mail confirmado');
nationalCheck(packageArchiveHash($db142->inner->tables[$archive142])===$before142&&$db142->inner->tables[$sync142][0]['last_nsu']==='24400','envio local não altera originais nem NSU');
// Build 37 real DANFSe through the bundled renderer. Persist one rendering per note,
// even when the actual ZIP size requires splitting and recalculation of the reports.
$pdfDb142=new PackageTestDb();$pdfM142=new PackageTestModel($pdfDb142);$pdfM142->configuration=$m142->configuration;
$pdfDb142->inner->tables[$archive142]=array_slice($db142->inner->tables[$archive142],0,37);$pdfDb142->inner->tables[$pdfM142->table('documents')]=[];
$renders142=0;$pdfPackage142=new MonthlyPackage($pdfM142,null,function($xml,$status)use(&$renders142){++$renders142;return Danfe::render($xml,$status);});
$emails142=0;$pdfDelivery142=new MonthlyDelivery($pdfM142,function()use(&$emails142){++$emails142;});$pdfQueue142=new PackageQueue($pdfM142,$pdfPackage142,$pdfDelivery142);
$job=$pdfQueue142->enqueueSend(array_replace($filters142,['format'=>'both']),['1111111111111111']);$maxRenders=0;
for($i=0;$i<100&&$job['status']!=='sent';++$i){$prior=$renders142;$job=$pdfQueue142->process($job['id']);$maxRenders=max($maxRenders,$renders142-$prior);nationalCheck(!in_array($job['status'],['failed','blocked'],true),'etapa real de PDF concluída');}
nationalCheck($job['status']==='sent'&&$renders142===37&&$maxRenders<=20,'DANFSe real gerado exatamente uma vez por nota em requisições curtas');
$allPdf=0;$allXml=0;foreach($job['parts'] as $part){$out=$pdfQueue142->download($job['id'],(int)$part['part_number']);$files=monthlyReadZip($out['bytes']);
 nationalCheck(strlen($out['bytes'])<=5242880,'cada anexo respeita tamanho compactado');
 $allPdf+=count(array_filter(array_keys($files),fn($n)=>str_contains($n,'/NFSe-')&&str_ends_with($n,'.pdf')));$allXml+=count(array_filter(array_keys($files),fn($n)=>str_ends_with($n,'.xml')));
 nationalCheck(isset($files['Fechamento_NFSe_2026-11.pdf'])&&str_contains($files['manifesto.csv'],'SHA-256 DANFSe'),'fechamento e hashes em cada parte');}
nationalCheck($allXml===37&&$allPdf===37&&$emails142===count($job['parts']),'todos XMLs/DANFSe presentes, envio automático completo');
// A manual preparation has no delivery intent. It must never send automatically.
$manual=$pdfQueue142->start(array_replace($filters142,['format'=>'both']),true);$manual=packageComplete($pdfQueue142,$manual['id']);
nationalCheck($manual['status']==='ready'&&!$manual['email_requested']&&$emails142===count($job['parts']),'preparação manual permanece disponível e não envia sem autorização');
// Complete an automatic month using only the local synchronized archive.
$auto142Db=new PackageTestDb();$auto142=new PackageTestModel($auto142Db);$auto142->configuration=$m142->configuration;
$sched142=\NfseNacional\MonthlySchedule::sanitize(['enabled'=>'1','recipient_ids'=>['1111111111111111'],'direction'=>'issued','format'=>'xml','sync_before'=>'0'],\NfseNacional\MonthlySchedule::defaults(),$auto142->configuration['accounting_recipients']);
$sched142['staff_id']='7';$sched142['environment']='2';$sched142['active_from']='2026-12';$auto142->configuration['monthly_closing']=$sched142;$auto142->configuration['environment']='2';
$auto142Db->inner->tables[db_prefix().'staff']=[['staffid'=>7,'active'=>1,'admin'=>1]];
$auto142Db->inner->tables[$archive142]=$db142->inner->tables[$archive142];$auto142Db->inner->tables[$auto142->table('documents')]=[];
$auto142Db->inner->tables[$sync142]=[['issuer_tax_id'=>$nationalTaxId,'environment'=>'2','last_nsu'=>'24400']];
$autoSent142=0;$autoDelivery142=new MonthlyDelivery($auto142,function($emails,$zip,$name)use(&$autoSent142,$auto142Db){
 $j=$auto142Db->inner->tables[db_prefix().'nfse_nacional_package_jobs'][0];
 nationalCheck($j['document_count']===$j['prepared_count']&&$j['status']==='sending','agendamento só envia depois de conferir e preparar todas as notas locais');
 nationalCheck(str_contains($zip,'Fechamento_NFSe_2026-11.pdf'),'envio automático contém relatório');++$autoSent142;
});
$monthly142=new \NfseNacional\MonthlyAutomation($auto142,fn()=>$autoDelivery142);$at142=new DateTimeImmutable('2026-12-01T11:00:00Z');
for($i=0;$i<30;++$i){$monthly142->run($at142->modify('+'.$i.' minutes'));$campaign142=$auto142Db->inner->tables[db_prefix().'nfse_nacional_monthly_closings'][0];if($campaign142['status']==='completed'){break;}}
nationalCheck($campaign142['status']==='completed'&&$autoSent142===1,'fechamento mensal prepara e envia sem botão manual');
$monthly142->run($at142->modify('+1 hour'));nationalCheck($autoSent142===1,'cron repetido não duplica campanha concluída');
nationalCheck(empty($auto142Db->inner->tables[db_prefix().'nfse_nacional_sync_runs'])&&$auto142Db->inner->tables[$sync142][0]['last_nsu']==='24400','preparação mensal local não cria lote de sincronização nem altera NSU');
echo "OK: $checks verificações; 1101 XMLs no mesmo ZIP, 37 DANFSe reais gerados uma vez, envio direto e preparação manual independentes.\n";
