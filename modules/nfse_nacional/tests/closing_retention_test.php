<?php
declare(strict_types=1);
// Real package/PDF pipeline, local synthetic XML and SMTP spy only.
ob_start();try{require __DIR__.'/closing_fiscal_test.php';}finally{ob_end_clean();}
use NfseNacional\{ClosingFiscalData,ClosingReport,MonthlyDelivery};
function retentionText(string $pdf): array {
 $file=tempnam(sys_get_temp_dir(),'retention_pdf_');file_put_contents($file,$pdf);
 try{$process=proc_open(['pdftotext','-layout',$file,'-'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
  $text=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
  nationalCheck(proc_close($process)===0,'Independent PDF text extraction: '.$err);return explode("\f",rtrim($text,"\f\n"));
 }finally{unlink($file);}
}
$base=$rows[0];$none=$base;$none['nfse_number']='601';
$none['fiscal']=['retention'=>'1','social_retention'=>'2','pis'=>'100.00','cofins'=>'200.00','iss_retained'=>'0.00','total_retained'=>'0.00'];
nationalCheck(ClosingFiscalData::retentionDocuments([$none])===[],'Own PIS/COFINS and zero retention never trigger annex');
$cancel=$base;$cancel['status']='cancelled';$cancel['nfse_number']='699';
nationalCheck(ClosingFiscalData::retentionDocuments([$cancel])===[],'Cancelled invoices never trigger or enter withholding annex');
$unknown=$none;$unknown['nfse_number']='602';$unknown['fiscal']=['retention'=>'2'];
nationalCheck(ClosingFiscalData::retentionDocuments([$unknown])===[$unknown]&&ClosingFiscalData::value($unknown,'iss_retained')===null,'ISS retention flag with missing value remains visible without invented amount');
foreach(['1','3','4','5','6','7','8','9'] as $flag){$d=$none;$d['fiscal']=['social_retention'=>$flag];nationalCheck(count(ClosingFiscalData::retentionDocuments([$d]))===1,'Social retention flag '.$flag.' triggers annex even with missing amount');}
foreach(['0','2',''] as $flag){$d=$none;$d['fiscal']=['social_retention'=>$flag];nationalCheck(ClosingFiscalData::retentionDocuments([$d])===[],'Non-retained social flag '.$flag.' does not trigger annex');}
foreach(['inss','irrf','social_retained','total_retained'] as $key){$d=$none;$d['fiscal']=[$key=>'0.01'];nationalCheck(count(ClosingFiscalData::retentionDocuments([$d]))===1,'Positive '.$key.' triggers annex');}
$d=$none;$d['fiscal']=['total_retained'=>'10.00','inss'=>'1.01','irrf'=>'2.02','social_retained'=>'3.03','iss_retained'=>'0.00'];
nationalCheck(ClosingFiscalData::value($d,'unallocated_retained')==='3.94'&&!ClosingFiscalData::retentionMismatch($d),'Residual uses exact cents without double counting own PIS/COFINS');
$d['fiscal']['total_retained']='1.00';nationalCheck(ClosingFiscalData::value($d,'unallocated_retained')===null&&ClosingFiscalData::retentionMismatch($d),'Conflicting official totals do not generate negative residual or alter XML values');
$eligible=ClosingFiscalData::retentionDocuments([$base,$none,$unknown,$cancel]);nationalCheck(count($eligible)===2,'Only authorized retained invoices enter annex');
$pages=retentionText(ClosingReport::render(['filters'=>$filters,'total'=>4],[$base,$none,$unknown,$cancel],$model->settings()));
$annexIndex=null;foreach($pages as $i=>$page){if(str_contains($page,'ANEXO EXCLUSIVO')){$annexIndex=$i;break;}}
nationalCheck($annexIndex!==null&&$annexIndex>0,'Retention list starts on an exclusive subsequent PDF page');
$annex=implode("\n",array_slice($pages,$annexIndex));
nationalCheck(str_contains($annex,'#500')&&str_contains($annex,'#602')&&!str_contains($annex,'#601')&&!str_contains($annex,'#699'),'Annex contains only eligible invoices; general notes and cancelled excluded');
nationalCheck(str_contains($annex,'Resumo das retenções')&&str_contains($annex,'IRRF')&&str_contains($annex,'Contribuições sociais'),'Annex includes dedicated withholding summary and tribute headings');
$noPages=retentionText(ClosingReport::render(['filters'=>$filters,'total'=>2],[$none,$cancel],$model->settings()));
nationalCheck(!str_contains(implode("\n",$noPages),'ANEXO EXCLUSIVO'),'No withholding annex when only cancelled invoice has retention');
$many=[];for($i=1;$i<=160;$i++){$d=$base;$d['nfse_number']=(string)(7000+$i);$d['recipient_name']='Tomador sintético com razão social extensa para verificar paginação '.$i;$many[]=$d;}
$manyPdf=ClosingReport::render(['filters'=>$filters,'total'=>count($many)],$many,$model->settings());
file_put_contents(sys_get_temp_dir().'/nfse-retentions-many.pdf',$manyPdf);$manyPages=retentionText($manyPdf);
$annexIndex=null;foreach($manyPages as $i=>$page){if(str_contains($page,'ANEXO EXCLUSIVO')){$annexIndex=$i;break;}}
$manyAnnex=implode("\n",array_slice($manyPages,$annexIndex));
for($i=1;$i<=160;$i++){nationalCheck(preg_match('/#'.(7000+$i).'\b/',$manyAnnex)===1,'Multipage annex preserves invoice '.(7000+$i));}
nationalCheck(str_contains($manyAnnex,'Resumo das retenções - Emitidas')&&str_contains($manyAnnex,'1.920,00'),'Multipage annex has exclusive summary and exact retention total');
// Add an official retained XML to the real package fixture, do not mutate existing rows.
$database->tables[$model->table('documents')][]=monthlyLocalRow(['xml'=>$source],8123);
foreach(['xml','pdf','both'] as $format){$selection=array_replace($filters,['format'=>$format]);$r=$package->report($selection);$zip=$package->build($selection,$r['fingerprint']);$contents=monthlyReadZip($zip['bytes']);
 nationalCheck(str_contains(implode("\n",retentionText($contents['Fechamento_NFSe_2026-11.pdf'])),'ANEXO EXCLUSIVO'),'Package '.$format.' includes updated conditional retention PDF');
}
$called=0;$delivery=new MonthlyDelivery($model,static function($emails,$zip)use(&$called){$contents=monthlyReadZip($zip);nationalCheck(str_contains(implode("\n",retentionText($contents['Fechamento_NFSe_2026-11.pdf'])),'ANEXO EXCLUSIVO'),'Accounting email attachment includes same retention annex');$called++;});
$model->configuration['accounting_recipients']=[['id'=>'1111111111111111','name'=>'Teste','email'=>'conta@example.invalid']];$nationalOptions['smtp_email']='remetente@example.invalid';$nationalPermissions['accounting_send']=true;$selection=array_replace($filters,['format'=>'xml']);$r=$package->report($selection);$delivery->send($selection,$r['fingerprint'],['1111111111111111']);
nationalCheck($called===1,'SMTP spy invoked exactly once, no external email');
echo 'OK: '.$checks." checks; conditional annex, cancellation exclusion, exact amounts, 160-note pagination, XML/PDF/both packages and accounting email. Offline only.\n";
