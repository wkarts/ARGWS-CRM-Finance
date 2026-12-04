<?php
declare(strict_types=1);
ob_start();try{require __DIR__.'/closing_retention_test.php';}finally{ob_end_clean();}
use NfseNacional\{ClosingReportGroups,ClosingFiscalData,ClosingReport,MonthlyPackage,Config};
$beforeChecks=$checks;
function groupedNote(string $number,string $code,string $municipal,string $series,bool $retained,string $status='authorized',string $direction='issued'): array {
 $d=$GLOBALS['rows'][0];$d['nfse_number']=$number;$d['status']=$status;$d['direction']=$direction;$d['service_amount']='100.01';
 $d['fiscal']=array_replace($d['fiscal'],['series'=>$series,'dps_number'=>(string)(100+(int)$number),'service_code'=>$code,'municipal_code'=>$municipal,
 'retention'=>$retained?'2':'1','social_retention'=>'0','iss_amount'=>'3.00','iss_retained'=>$retained?'3.00':'0.00',
 'social_retained'=>'0.00','inss'=>'0.00','irrf'=>'0.00','total_retained'=>$retained?'3.00':'0.00','net'=>$retained?'97.01':'100.01']);
 $d['recipient_name']='Tomador demonstrativo '.$number.' série '.$series;return $d;
}
$groupRows=[groupedNote('10','171901','A','2',false),groupedNote('2','171901','A','1',false),groupedNote('3','171901','A','1',true),
 groupedNote('4','080101','','3',false),groupedNote('5','171901','B','1',true),groupedNote('5','171901','B','2',true),
 groupedNote('6','','','',false),groupedNote('7','171901','A','4',true,'cancelled'),groupedNote('8','171901','A','1',true,'authorized','received')];
$groups=ClosingReportGroups::groups($groupRows);
nationalCheck(count($groups)===3&&$groups[0]['status']==='authorized'&&$groups[1]['status']==='cancelled'&&$groups[2]['direction']==='received','Status and role stay in distinct ordered groups');
nationalCheck(ClosingReportGroups::groups(array_reverse($groupRows))===$groups,'Group and row order is stable regardless of incoming archive order');
$leaves=[];foreach($groups as $g){foreach($g['services'] as $s){foreach($s['retentions'] as $b){foreach($b['documents'] as $d){$leaves[]=$d;}}}}
nationalCheck(count($leaves)===count($groupRows),'Grouping preserves every invoice including same number with distinct series');
$serviceA=array_values(array_filter($groups[0]['services'],fn($s)=>$s['national_code']==='171901'&&$s['municipal_code']==='A'))[0];
nationalCheck(count($serviceA['retentions'])===2&&array_column($serviceA['retentions'][0]['documents'],'nfse_number')===['2','10'],'Service has separate withheld/non-withheld groups, invoice numbers sorted numerically');
nationalCheck(ClosingFiscalData::totalLabel($serviceA['documents'],'service_amount')==='300,03'&&ClosingFiscalData::totalLabel($serviceA['documents'],'total_retained')==='3,00','Service subtotals combine its retention groups in exact cents');
nationalCheck(count($groups[0]['services'])===4,'Missing national code and distinct municipal codes are not merged or replaced by current settings');
nationalCheck(count(ClosingFiscalData::retentionDocuments($groupRows))===4,'Cancelled retention is grouped in the report but excluded from retention annex');
$settings=$model->settings();$settings['series']='49999';$settings['service']['national_code']='999999';
$summaries=[];
foreach(['synthetic','analytical'] as $type){
 $selection=array_replace($filters,['report_type'=>$type]);$bytes=ClosingReport::render(['filters'=>$selection,'total'=>count($groupRows)],$groupRows,$settings);
 $text=implode("\n",retentionText($bytes));$summaries[$type]=$text;
 nationalCheck(str_contains($text,ClosingReportGroups::TYPES[$type])&&str_contains($text,'DPS')&&str_contains($text,'Subtotal serviço 171901'),'Selected model identifies itself and shows official DPS series/service totals');
 nationalCheck(!str_contains($text,'999999')&&!str_contains($text,'49999'),'Current service/series settings never overwrite XML metadata');
 nationalCheck(str_contains($text,'Sem retenção informada')&&str_contains($text,'Com retenção')&&str_contains($text,'Canceladas'),'Service, retention and status groups appear in rendered PDF');
 nationalCheck(str_contains($text,'ANEXO EXCLUSIVO')&&str_contains($text,'Resumo das retenções'),'Both models preserve exclusive withholding pages');
 nationalCheck(str_contains($text,'BASES DE CÁLCULO')===($type==='analytical'),'Only analytical model adds detailed calculation bases');
 file_put_contents(sys_get_temp_dir().'/nfse-closing-grouped-'.$type.'.pdf',$bytes);
}
nationalReject(fn()=>ClosingReportGroups::type('anything'),'Unknown report model rejected');
nationalReject(fn()=>ClosingReportGroups::type([]),'Array report model rejected');
foreach(['wrong',[],null] as $bad){nationalReject(fn()=>Config::sanitize(['closing_report'=>$bad]),'Settings reject unsupported report defaults');}
nationalReject(fn()=>MonthlyPackage::filters(array_replace($filters,['report_type'=>'analytical-malformed'])),'Long unsupported report value cannot be silently truncated into a valid model');
$saved=$model->configuration['closing_report']??'synthetic';$model->configuration['closing_report']='analytical';
$default=$package->report($filters);$explicit=$package->report(array_replace($filters,['report_type'=>'synthetic']));
nationalCheck($default['filters']['report_type']==='analytical'&&$explicit['filters']['report_type']==='synthetic','Default is configurable and explicit choice overrides it for one generation');
nationalCheck($default['fingerprint']!==$explicit['fingerprint'],'Report model belongs to reviewed package identity');
nationalReject(fn()=>$package->closing(array_replace($filters,['report_type'=>'synthetic']),$default['fingerprint']),'Changing model after review requires a new package confirmation');
$download=$package->closing($filters,$default['fingerprint']);nationalCheck(str_contains($download['filename'],'Analitico'),'Standalone filename identifies chosen report model');
$bundle=$package->build($filters,$default['fingerprint']);$zip=monthlyReadZip($bundle['bytes']);nationalCheck(str_contains($bundle['filename'],'Analitico'),'ZIP filename distinguishes analytical and synthetic packages');
nationalCheck(str_contains(implode("\n",retentionText($zip['Fechamento_NFSe_2026-11.pdf'])),'Analítico'),'Email/download ZIP uses configured model in its PDF');
$model->configuration['closing_report']=$saved;
echo 'OK: '.($checks-$beforeChecks)." grouping/model checks; immutable series, role/status/service/retention separation, exact subtotals, review identity and ZIP. No network/SMTP.\n";
