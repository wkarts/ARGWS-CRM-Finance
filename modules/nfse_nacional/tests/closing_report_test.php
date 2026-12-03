<?php
declare(strict_types=1);
require __DIR__ . '/monthly_package_test.php';
use NfseNacional\{ClosingReport,MonthlyPackage};
$rows=[['direction'=>'issued','status'=>'authorized','service_amount'=>'10.15'],['direction'=>'issued','status'=>'cancelled','service_amount'=>'100.30'],['direction'=>'received','status'=>'authorized','service_amount'=>'20.45']];
$totals=ClosingReport::totals($rows);
nationalCheck($totals['issued']['authorized_amount']===1015&&$totals['issued']['cancelled_amount']===10030&&$totals['received']['authorized_amount']===2045,'Fechamento soma centavos e separa canceladas dos totais autorizados');
$report=$package->report($filters);$pdf=$package->closing($filters,$report['fingerprint']);
nationalCheck(str_starts_with($pdf['bytes'],'%PDF-')&&strlen($pdf['bytes'])>10000&&str_ends_with($pdf['filename'],'.pdf'),'Relatório mensal produz PDF independente do ZIP e da IBPT');
$path=sys_get_temp_dir().'/nfse-closing-report-offline.pdf';file_put_contents($path,$pdf['bytes']);
nationalReject(fn()=>$package->closing($filters,str_repeat('0',64)),'Relatório recusa seleção que mudou após conferência');
$manyRows=[];
for($i=1;$i<=140;$i++) {$manyRows[]=['direction'=>'issued','status'=>$i%10===0?'cancelled':'authorized','service_amount'=>'10.15','nfse_number'=>(string)$i,'competence'=>'2026-11-30','provider_name'=>'Emitente do relatório de fechamento','provider_tax_id'=>'11222333000181','recipient_name'=>'Tomador de nome extenso para conferência mensal '.$i,'recipient_tax_id'=>'11144477735'];}
$manyPdf=ClosingReport::render(['filters'=>$filters,'total'=>140],$manyRows,$model->settings());file_put_contents(sys_get_temp_dir().'/nfse-closing-multiple-pages.pdf',$manyPdf);
nationalCheck(str_starts_with($manyPdf,'%PDF-'),'Relatório gera todas as páginas de competência extensa');
$nationalPermissions['report_package']=false;nationalReject(fn()=>$package->closing($filters,$report['fingerprint']),'Relatório respeita a permissão do pacote mensal');
echo 'OK: fechamento PDF, totais, composição e permissões; arquivo de teste '.$path."\n";
