<?php
declare(strict_types=1);
require __DIR__.'/preview_views_test.php';
function db_prefix(){return 'fixture_';}
$ci=&get_instance();$ci->db=new class {function __call($n,$a){return $this;}function result_array(){return [];}};$ci->load=new class{function model($n){}};$ci->payment_modes_model=new class{};
function nfse_nacional_client_allowed($id){return true;}
function nfse_nacional_settings_url(){return admin_url('settings?group=nfse_nacional');}
foreach ([['1','0',false],['1','1',true],['2','0',true],['2','1',true]] as [$env,$flag,$visible]) {
    $doc=['id'=>8,'client_id'=>12,'invoice_id'=>51,'status'=>'draft','environment'=>$env,'recipient_name'=>'Tomador de teste'];
    $params=['settings'=>['show_production_environment'=>$flag], 'invoice'=>['id'=>51,'clientid'=>12,'status'=>2], 'documents'=>[$doc],'environment'=>$env,'can'=>[]];
    $html=previewViewRender('invoice_panel',$params);$xp=previewViewDom($html);
    previewViewCheck(($xp->query('//th[normalize-space()="Ambiente"]')->length===1)===$visible,'invoice column follows badge policy');
    previewViewCheck($xp->query('//table//tbody/tr[1]/td')->length===($visible?4:3),'invoice headers and cells stay aligned');
    $params=['settings'=>['show_production_environment'=>$flag], 'client'=>(object)['userid'=>12], 'profile'=>[], 'recipients'=>[], 'invoices'=>[], 'documents'=>[$doc], 'emission_environment'=>$env,'danfe_status'=>['available'=>true]];
    $xp=previewViewDom(previewViewRender('client_tab',$params));
    previewViewCheck(($xp->query('//th[normalize-space()="Ambiente"]')->length===1)===$visible,'client history follows badge policy');
    $params=['settings'=>['show_production_environment'=>$flag], 'record'=>['id'=>9,'environment'=>$env]];
    $xp=previewViewDom(previewViewRender('log_detail',$params));
    previewViewCheck(($xp->query('//p[normalize-space()="Ambiente"]')->length===1)===$visible,'log label never appears without a value');
    $params=['settings'=>['show_production_environment'=>$flag],'type'=>'paid','automation'=>['mode'=>'selected','delay_minutes'=>0],'clients'=>[['userid'=>12,'company'=>'Cliente','active'=>1]],'targets'=>[], 'recipients'=>[], 'selected_client'=>0, 'jobs'=>[['id'=>5,'invoice_id'=>51,'client_id'=>12,'environment'=>$env,'due_at'=>'2026-11-25','status'=>'pending','document_id'=>null,'recipient_name'=>'Tomador']], 'page'=>1,'pages'=>1];
    $xp=previewViewDom(previewViewRender('automation',$params));
    previewViewCheck(($xp->query('//th[normalize-space()="Ambiente"]')->length===1)===$visible,'automation column follows badge policy');
    previewViewCheck($xp->query('//table[contains(@class,"table-hover")]/tbody/tr[1]/td')->length===($visible?6:5),'queue cells stay aligned');
}
$docs=[['id'=>8,'client_id'=>12,'invoice_id'=>51,'status'=>'draft','environment'=>'1'],['id'=>9,'client_id'=>12,'invoice_id'=>51,'status'=>'draft','environment'=>'2']];
$xp=previewViewDom(previewViewRender('invoice_panel',['documents'=>$docs,'invoice'=>['id'=>51,'clientid'=>12,'status'=>2],'settings'=>['show_production_environment'=>'0'],'environment'=>'1','can'=>[]]));
previewViewCheck($xp->query('//th[normalize-space()="Ambiente"]')->length===1 && str_contains($xp->document->textContent,'Homologação'),'mixed environments always identify homologation');
$data=$base;$data['document']=['id'=>8,'status'=>'draft','environment'=>'1','invoice_id'=>51,'client_id'=>12];$data['can_delete_local_draft']=true;
$xp=previewViewDom(previewViewRender('document',$data));
previewViewCheck($xp->query('//div[contains(@class,"nfse-document-primary-actions")]//button')->length===3,'save validate transmit preserved');
previewViewCheck($xp->query('//div[contains(@class,"nfse-document-danger-actions")]//button')->length===1,'delete separate from primary actions');
previewViewCheck($xp->query('//form[@id="nfse-document-form"]//div[contains(@class,"nfse-document-footer")]')->length>0,'action buttons retain native form owner');
echo "OK: conditional environment columns across views and preserved emission footer actions.\n";
