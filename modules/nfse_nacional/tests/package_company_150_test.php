<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){exit;}
ob_start();try{require __DIR__.'/monthly_package_test.php';}finally{ob_end_clean();}
use NfseNacional\{PackageCompany,MonthlyDelivery,Mailer,ClosingReport,ZipBuilder};
$checks=0;
final class CompanyMail150 {
 public array $state=[],$sent=[];
 public function clear($attachments=false){$this->state=[];}public function set_mailtype($v){$this->state['type']=$v;}public function set_newline($v){}
 public function from($address,$label){$this->state['from']=[$address,$label];}public function to($v){$this->state['to']=$v;}public function subject($v){$this->state['subject']=$v;}public function message($v){$this->state['body']=$v;}
 public function attach($bytes,$kind,$name,$mime){$this->state['attachments'][]=[$name,$mime,hash('sha256',$bytes)];}public function send(){$this->sent[]=$this->state;return true;}
}
$mail=new CompanyMail150();$monthlyCi->email=$mail;
$nationalOptions['companyname']='REMETENTE COMPARTILHADO';$nationalOptions['company_vat']='00000000000000';$nationalOptions['smtp_email']='support@example.invalid';
$recipients=[['id'=>'1111111111111111','name'=>'Contabilidade','email'=>'accounting@example.invalid']];
$companies=[['name'=>'Hospital Exemplo Ltda','tax_id'=>'11222333000181','label'=>'11.222.333/0001-81'],['name'=>'Clínica Modelo Ltda','tax_id'=>'04252011000110','label'=>'04.252.011/0001-10']];
$periodFilters=['month'=>'2026-11','environment'=>'1','direction'=>'both','format'=>'both','report_type'=>'analytical'];
$link=['url'=>'https://crm.example.invalid/tenant/nfse_nacional/package_download/index/'.str_repeat('a',64),'expires_at'=>gmdate('Y-m-d H:i:s',time()+86400)];
$zip=new ZipBuilder();$zip->add('fixture.xml','<synthetic/>');$bytes=$zip->finish();
foreach($companies as $i=>$company){
 $nationalTaxId=$company['tax_id'];
 $model->configuration['provider']['name']=$company['name'];$model->configuration['provider']['tax_id']=$company['tax_id'];$model->configuration['accounting_recipients']=$recipients;
 $delivery=new MonthlyDelivery($model);
 $prepared=['link'=>$link,'sha256'=>hash('sha256',$bytes),'byte_size'=>strlen($bytes),'filename'=>'Pacote.zip','count'=>34];
 $delivery->deliverPrepared($periodFilters,hash('sha256','company-link-'.$i),['1111111111111111'],$prepared,static function(){});
 $msg=$mail->sent[array_key_last($mail->sent)];
 nationalCheck(str_contains($msg['subject'],$company['name'])&&str_contains($msg['subject'],$company['label'])&&str_contains($msg['subject'],'11/2026'),'assunto identifica empresa, CNPJ e competência');
 nationalCheck(str_contains($msg['body'],'Empresa: '.$company['name'])&&str_contains($msg['body'],'CPF/CNPJ: '.$company['label'])&&str_contains($msg['body'],'Ambiente: Produção'),'corpo identifica emitente e ambiente');
 nationalCheck($msg['from']===['support@example.invalid',$company['name']]&&!str_contains($msg['body'],'REMETENTE COMPARTILHADO'),'SMTP compartilhado não substitui a empresa fiscal');
 nationalCheck(empty($msg['attachments'])&&$mail->state===[],'link leve e limpeza do estado após cada mensagem');
 $legacy=['bytes'=>$bytes,'sha256'=>hash('sha256',$bytes),'filename'=>'Pacote.zip','count'=>34];
 $delivery->deliverPrepared($periodFilters,hash('sha256','company-attachment-'.$i),['1111111111111111'],$legacy,static function(){});
 $attached=$mail->sent[array_key_last($mail->sent)];nationalCheck(str_contains($attached['subject'],$company['label'])&&str_contains($attached['body'],$company['name'])&&count($attached['attachments'])===1,'modo com anexo também recebe a empresa do pacote');
 $report=ClosingReport::render(['filters'=>$periodFilters,'total'=>0],[],$model->settings());$tmp=tempnam(sys_get_temp_dir(),'nfse-company-pdf-');
 try{
  file_put_contents($tmp,$report);$p=proc_open(['pdftotext','-layout',$tmp,'-'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$text=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);
  nationalCheck($code===0&&str_contains($text,$company['name'])&&str_contains($text,$company['label']),'PDF real exibe empresa e CNPJ corretos');
  nationalCheck(!str_contains($text,$companies[1-$i]['name']),'relatório não mistura empresas');
 }finally{unlink($tmp);}
}
nationalCheck($mail->sent[0]['subject']!==$mail->sent[2]['subject'],'duas empresas na mesma competência têm assuntos distintos');
nationalCheck(!str_contains($mail->sent[2]['body'],$companies[0]['name'])&&!str_contains($mail->sent[2]['body'],$companies[0]['label']),'segunda mensagem não retém identificação da primeira');
Mailer::sendPackageLink(['accounting@example.invalid'],$link,'2026-11','2',34,$companies[1]);$test=$mail->sent[4];nationalCheck(str_contains($test['subject'],'[HOMOLOGAÇÃO]')&&str_contains($test['body'],'Ambiente: Homologação'),'identificação preserva homologação');
$cpf=PackageCompany::fromSettings(['provider'=>['name'=>"Autônomo\r\nNome",'tax_id'=>'52998224725']]);nationalCheck($cpf['tax_id_label']==='529.982.247-25'&&!str_contains(PackageCompany::subject($cpf),"\n"),'CPF e nome sem injeção de cabeçalhos');
nationalReject(fn()=>PackageCompany::fromSettings(['provider'=>$companies[0]],$companies[1]['tax_id']),'emitente divergente não recebe identificação de outra empresa');
echo "OK: $checks verificações de identificação por empresa nos e-mails por link/anexo e PDFs reais.\n";
