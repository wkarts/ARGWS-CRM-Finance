<?php
declare(strict_types=1);define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
$permissions=['report_crm','national_view','report_issued'];function nfse_nacional_can($cap){return in_array($cap,$GLOBALS['permissions'],true);}function nfse_nacional_status_label($s){return $s;}
use NfseNacional\Reports as R;
$checks=0;function check($ok,$msg){if(!$ok){throw new RuntimeException($msg);} $GLOBALS['checks']++;}
function refuses($fn){try{$fn();}catch(RuntimeException|InvalidArgumentException){check(true,'reject');return;}throw new RuntimeException('Expected rejection');}
$rows=[];for($i=1;$i<=305;$i++){$rows[]=['id'=>$i,'status'=>$i<=300?'authorized':'cancelled','nfse_number'=>(string)$i,'service_amount'=>'238.10','recipient_name'=>'Tomador '.($i%3),'recipient_tax_id'=>(string)($i%3),'competence'=>'2026-10-15','created_at'=>'2026-11-25'];}
$r=new R(null,static fn($f)=>$rows);
$f=R::filters(['source'=>'crm','environment'=>'1','date_from'=>'2026-10-01','date_to'=>'2026-10-31']);$report=$r->build($f);
check($report['total']===305&&count($report['rows'])===50&&$report['pages']===7,'all filtered documents counted beyond grid page or 200-item batch');
check($report['summary']['authorized']['amount']===7143000&&$report['summary']['cancelled']['amount']===119050,'authorized and cancelled values kept separate with exact decimal arithmetic');
$f['page']=7;$report=$r->build($f);check(count($report['rows'])===5&&$report['rows'][0]['id']===301,'last page accurate');
$f['page']=1;$f['group']='recipient';$report=$r->build($f);check($report['groups']===3&&array_sum(array_column($report['rows'],'count'))===305,'recipient consolidation retains all docs');
$f['group']='month';$report=$r->build($f);check($report['rows'][0]['label']==='2026-10'&&$report['rows'][0]['authorized']===7143000,'monthly fiscal amounts');
$f['basis']='emission';check($r->build($f)['total']===0,'competence and creation period are distinct');
$f['basis']='competence';$f['group']='documents';$export=[];$r->build($f,static function($row)use(&$export){$export[]=$row;});check(count($export)===305,'export contains full filter, not visible page');
check(R::csvCell('=HYPERLINK("x")')[0]==="'"&&R::csvCell('Nome')==='Nome','spreadsheet formula escaped');
refuses(fn()=>R::filters(['source'=>'received','environment'=>'1']));
refuses(fn()=>R::filters(['source'=>'crm','environment'=>'1','date_from'=>'2026-02-30']));
refuses(fn()=>R::filters(['source'=>'crm','environment'=>'1','group'=>'unsafe']));
refuses(fn()=>R::filters(['source'=>'crm','environment'=>'1','date_from'=>'2026-11-01','date_to'=>'2026-10-01']));
$permissions=[];refuses(fn()=>$r->build($f));
echo "OK: $checks verificações de relatórios, totais, consolidação, período, exportação e permissões.\n";
