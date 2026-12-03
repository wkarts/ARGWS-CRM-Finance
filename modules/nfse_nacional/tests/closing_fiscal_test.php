<?php
declare(strict_types=1);
ob_start();require __DIR__.'/closing_report_test.php';ob_end_clean();
use NfseNacional\{ClosingFiscalData,ClosingReport,NfseDocument,ReportBranding};
$source=nationalNote(500,$nationalTaxId,'11144477735')['xml'];
$source=str_replace('<DPS versao=', '<valores><vCalcAjusteBCISSQN>10.00</vCalcAjusteBCISSQN><vCalcBM>5.00</vCalcBM><vBC>80.00</vBC><pAliqAplic>5.0000</pAliqAplic><vISSQN>4.00</vISSQN><vTotalRet>12.00</vTotalRet><vLiq>85.00</vLiq></valores><DPS versao=',$source);
$source=str_replace('<trib><tribMun>','<vDescCondIncond><vDescIncond>2.00</vDescIncond><vDescCond>1.00</vDescCond></vDescCondIncond><trib><tribMun>',$source);
$source=str_replace('<tpRetISSQN>1','<tpRetISSQN>2',$source);
$source=str_replace('</tribMun>','</tribMun><tribFed><piscofins><vBCPisCofins>90.00</vBCPisCofins><vPis>1.10</vPis><vCofins>2.20</vCofins><tpRetPisCofins>1</tpRetPisCofins></piscofins><vRetCP>3.00</vRetCP><vRetIRRF>2.00</vRetIRRF><vRetCSLL>3.00</vRetCSLL></tribFed>',$source);
$source=str_replace('</infNFSe>','<IBSCBS><valores><vBC>85.00</vBC><uf><pAliqEfetUF>0.1000</pAliqEfetUF></uf><mun><pAliqEfetMun>0.2000</pAliqEfetMun></mun><fed><pAliqEfetCBS>0.9000</pAliqEfetCBS></fed></valores><totCIBS><gIBS><gIBSUFTot><vIBSUF>0.09</vIBSUF></gIBSUFTot><gIBSMunTot><vIBSMun>0.17</vIBSMun></gIBSMunTot><vIBSTot>0.26</vIBSTot></gIBS><gCBS><vCBS>0.77</vCBS></gCBS><vTotNF>101.03</vTotNF></totCIBS></IBSCBS></infNFSe>',$source);
$f=ClosingFiscalData::read(new NfseDocument($source));
nationalCheck($f['iss_base']==='80.00'&&$f['iss_amount']==='4.00'&&$f['iss_rate']==='5.0000'&&$f['iss_retained']==='4.00','ISS base/rate and retained amount use authorized XML');
nationalCheck($f['total_retained']==='12.00'&&$f['pis']==='1.10'&&$f['cofins']==='2.20'&&$f['social_retained']==='3.00','Own PIS/COFINS never modify the official retention total');
nationalCheck($f['ibs_uf']==='0.09'&&$f['ibs_municipal']==='0.17'&&$f['cbs']==='0.77'&&$f['total_nf']==='101.03','IBS/CBS extraction uses authorized totals');
$missing=ClosingFiscalData::read(new NfseDocument(nationalNote(501,$nationalTaxId,'11144477735')['xml']));
nationalCheck($missing['iss_base']===null&&$missing['iss_amount']===null&&$missing['iss_retained']==='0.00','Missing amounts remain null; explicitly not retained is zero');
$rows=[['service_amount'=>'100.00','fiscal'=>$f],['service_amount'=>'100.00','fiscal'=>$missing]];
nationalCheck(ClosingFiscalData::totalLabel($rows,'iss_base')==='80,00*'&&ClosingFiscalData::totalLabel([$rows[1]],'iss_base')==='—','Partial and absent totals are identified');
nationalCheck(ClosingFiscalData::money(ClosingFiscalData::minor('9999999999999.99'))==='9.999.999.999.999,99','Money uses integer cents at schema precision');
$nationalPermissions['report_package']=true;
$rows[0]+= ['direction'=>'issued','status'=>'authorized','nfse_number'=>'500','competence'=>'2026-11-10','issued_at'=>'2026-12-01T10:00:00-03:00','provider_name'=>'Emitente sintético','provider_tax_id'=>$nationalTaxId,'recipient_name'=>'Tomador sintético','recipient_tax_id'=>'11144477735'];
$rows[1]=$rows[0];$rows[1]['status']='cancelled';$rows[1]['fiscal']=$missing;$rows[1]['nfse_number']='501';
$pdf=ClosingReport::render(['filters'=>$filters,'total'=>2],$rows,$model->settings());file_put_contents(sys_get_temp_dir().'/nfse-closing-fiscal.pdf',$pdf);
function get_upload_path_by_type($type){return $GLOBALS['brandRoot']??'';}
$brandRoot=sys_get_temp_dir().'/nfse-branding-'.bin2hex(random_bytes(4));mkdir($brandRoot);
try{
 file_put_contents($brandRoot.'/logo.png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAwAAAAICAIAAABChommAAAAEUlEQVR4nGMQcdtCEDGMKgIAUY5lQaJPajsAAAAASUVORK5CYII='));
 $nationalOptions['company_logo']='logo.png';nationalCheck(ReportBranding::logo()['path']===realpath($brandRoot.'/logo.png'),'Native company logo reused');
 $branded=ClosingReport::render(['filters'=>$filters,'total'=>2],$rows,$model->settings());file_put_contents(sys_get_temp_dir().'/nfse-closing-branded.pdf',$branded);nationalCheck(str_starts_with($branded,'%PDF-'),'Validated logo bytes render through isolated PDF engine');
 $nationalOptions['company_logo']='../logo.png';nationalCheck(ReportBranding::logo()===null,'Logo traversal rejected');
 $nationalOptions['company_logo']='link.png';symlink('/etc/passwd',$brandRoot.'/link.png');nationalCheck(ReportBranding::logo()===null,'External logo symlink rejected');
}finally{if(is_link($brandRoot.'/link.png')){unlink($brandRoot.'/link.png');}unlink($brandRoot.'/logo.png');rmdir($brandRoot);unset($nationalOptions['company_logo']);}
echo "OK: fiscal extraction, exact totals, missing fields, retention separation, branding containment, report PDF\n";
