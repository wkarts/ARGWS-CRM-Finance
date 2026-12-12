<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
use NfseNacional\Mailer;
final class LinkMail147 {
 public array $state=[],$sent=[]; public function clear($a=false){$this->state=[];}public function set_mailtype($v){$this->state['type']=$v;}public function set_newline($v){}
 public function from(...$v){$this->state['from']=$v;}public function to($v){$this->state['to']=$v;}public function subject($v){$this->state['subject']=$v;}public function message($v){$this->state['body']=$v;}
 public function attach(...$v){throw new RuntimeException('Link mail must never attach a ZIP or PDF');}public function send(){ $this->sent[]=$this->state;return true; }
}
final class MailLoad147 {public function library($name){if($name!=='email'){throw new RuntimeException('Unexpected library');}}}
$ci=(object)['email'=>new LinkMail147(),'load'=>new MailLoad147()];function &get_instance(){return $GLOBALS['ci'];}function get_option($name){return ['smtp_email'=>'nfse@example.invalid','companyname'=>'Empresa de teste'][$name]??'';}
$checks=0;function mailCheck147($ok,$m){if(!$ok){throw new RuntimeException($m);}++$GLOBALS['checks'];}
$link=['url'=>'https://crm.example.invalid/tenant/nfse_nacional/package_download/index/'.str_repeat('a',64),'expires_at'=>gmdate('Y-m-d H:i:s',time()+30*86400)];
Mailer::sendPackageLink(['accounting@example.invalid'],$link,'2026-11','1',1398);$message=$ci->email->sent[0];
mailCheck147(count($ci->email->sent)===1&&$ci->email->state===[],'one message and native state cleared');
mailCheck147($message['type']==='text'&&str_contains($message['body'],$link['url'])&&str_contains($message['body'],'1398 notas')&&str_contains($message['body'],'relatório de fechamento'),'link and complete package information');
mailCheck147(str_contains($message['body'],'Disponível até')&&str_contains($message['body'],'horário de Brasília'),'expiration is shown in local time');
Mailer::sendPackageLink(['accounting@example.invalid'],$link,'2026-11','2',1);mailCheck147(str_contains($ci->email->sent[1]['subject'],'HOMOLOGAÇÃO'),'test environment clearly identified');
foreach([array_replace($link,['url'=>'http://crm.example.invalid/file']),array_replace($link,['expires_at'=>'2000-01-01 00:00:00']),array_replace($link,['url'=>"https://crm.example.invalid/\r\nX: injection"])] as $bad){try{Mailer::sendPackageLink(['accounting@example.invalid'],$bad,'2026-11','1',1);throw new LogicException('Rejected expected');}catch(InvalidArgumentException $e){++$checks;}}
mailCheck147(count($ci->email->sent)===2,'invalid links never reach SMTP');
echo "OK: $checks verificações do e-mail por link sem anexos.\n";
