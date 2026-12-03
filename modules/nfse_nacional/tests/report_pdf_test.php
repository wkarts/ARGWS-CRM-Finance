<?php
declare(strict_types=1);
define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
function nfse_nacional_can($cap){return true;}
function nfse_nacional_status_label($s){return ['authorized'=>'Autorizada','cancelled'=>'Cancelada','draft'=>'Rascunho'][$s]??$s;}
use NfseNacional\{Reports,ReportPdf,Config,EnvironmentDisplay};
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
check(EnvironmentDisplay::label('1')==='','production hidden by default');
check(EnvironmentDisplay::label('1',['show_production_environment'=>'1'])==='Produção','production opt-in');
check(str_contains(EnvironmentDisplay::label('2'),'Homologação'),'homologation always visible');
check(str_contains(EnvironmentDisplay::label('2',['show_production_environment'=>'0']),'Homologação'),'homologation cannot be hidden');
check(Config::sanitize(['show_production_environment'=>'1'])['show_production_environment']==='1','display option saves');
$rows=[];
for($i=1;$i<=127;$i++){$rows[]=['id'=>$i,'status'=>$i%3===0?'cancelled':'authorized','nfse_number'=>(string)$i,'service_amount'=>'238.10','recipient_name'=>'TOMADOR DE TESTE '.$i,'recipient_tax_id'=>'DOCUMENTO SINTÉTICO','client_name'=>'Cliente sintético '.$i,'invoice_id'=>1000+$i,'competence'=>'2026-10-15','created_at'=>'2026-11-25'];}
$reports=new Reports(null,static fn($f)=>$rows);$f=Reports::filters(['source'=>'crm','environment'=>'1','date_from'=>'2026-10-01','date_to'=>'2026-10-31','page'=>3]);
$settings=Config::defaults();$settings['provider']=['name'=>'EMPRESA SINTÉTICA PARA TESTES','tax_id'=>'11222333000181'];
$pdf=ReportPdf::render($reports,$f,$settings);check(str_starts_with($pdf,'%PDF-'),'standalone PDF binary');
$dir=$argv[1]??sys_get_temp_dir();if(!is_dir($dir))mkdir($dir,0700,true);file_put_contents($dir.'/report-detailed.pdf',$pdf);
$f['group']='recipient';file_put_contents($dir.'/report-grouped.pdf',ReportPdf::render($reports,$f,$settings));
$f['source']='received';$f['environment']='2';$f['group']='documents';file_put_contents($dir.'/report-homologation.pdf',ReportPdf::render(new Reports(null,static fn($f)=>[]),$f,$settings));
echo "OK: environment policy and standalone multipage PDF fixtures.\n";
