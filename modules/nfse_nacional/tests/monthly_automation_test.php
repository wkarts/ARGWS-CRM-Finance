<?php
declare(strict_types=1);
ob_start();require __DIR__.'/national_service_test.php';ob_end_clean();
use NfseNacional\{Config,MonthlySchedule,MonthlyAutomation,MonthlyDelivery,MonthlyPackage,AutomationContext,NfseDocument};
$checks=0;
$recipients=[['id'=>'1111111111111111','name'=>'Contabilidade','email'=>'contabilidade@example.invalid']];
$c=MonthlySchedule::defaults();
nationalCheck($c['enabled']==='0'&&$c['day']==='1'&&$c['time']==='08:00','Padrão desligado e dia 1 às 08:00');
$c=MonthlySchedule::sanitize(['enabled'=>'1','recipient_ids'=>['1111111111111111'],'direction'=>'separate'],$c,$recipients);
$c['active_from']='2026-12';$c['staff_id']='7';$c['environment']='2';$c['sync_before']='0';
nationalCheck(MonthlySchedule::period($c,new DateTimeImmutable('2026-12-01T10:59:59Z'))===null,'Não antecipa horário no fuso Bahia');
nationalCheck(MonthlySchedule::period($c,new DateTimeImmutable('2026-12-01T11:00:00Z'))['month']==='2026-11','Dia 1 fecha exatamente o mês anterior');
nationalCheck(MonthlySchedule::period($c,new DateTimeImmutable('2027-01-01T11:00:00Z'))['month']==='2026-12','Virada de ano preserva competência');
$end=array_replace($c,['day'=>'31']);nationalCheck(MonthlySchedule::period($end,new DateTimeImmutable('2027-02-28T11:00:00Z'))['month']==='2027-01','Dia 31 usa último dia de fevereiro');
$end['active_from']='2028-01';nationalCheck(MonthlySchedule::period($end,new DateTimeImmutable('2028-02-28T11:00:00Z'))===null&&MonthlySchedule::period($end,new DateTimeImmutable('2028-02-29T11:00:00Z'))['month']==='2028-01','Ano bissexto usa dia 29');
foreach([['day'=>'0'],['day'=>'32'],['time'=>'24:00'],['timezone'=>'x'],['direction'=>'anything'],['format'=>'zip'],['staff_id'=>'99'],['recipient_ids'=>['2222222222222222']],['enabled'=>'1','recipient_ids'=>[]]] as $bad){nationalReject(fn()=>MonthlySchedule::sanitize($bad,$c,$recipients),'Parâmetro ou destinatário inválido rejeitado');}
$settings=Config::sanitize(['monthly_closing'=>['enabled'=>'1','recipient_ids'=>['1111111111111111'],'day'=>'5','time'=>'09:30']],['accounting_recipients'=>$recipients]);nationalCheck($settings['monthly_closing']['day']==='5'&&$settings['monthly_closing']['staff_id']==='0','Sanitização integrada preserva responsável definido apenas no servidor');

final class MonthlyWorkerModel {
 public array $configuration;public array $keys=[];
 public function __construct(public $db,private $base){$this->configuration=$base->settings();}
 public function settings(){return $this->configuration;} public function crypto(){return $this->base->crypto();}public function table($suffix){return db_prefix().'nfse_nacional_'.$suffix;}
 public function lock($key,$operation){if(isset($this->keys[$key])){throw new RuntimeException('Busy');}$this->keys[$key]=true;try{return $operation();}finally{unset($this->keys[$key]);}}
}
final class MonthlyWorkerMail {public function clear(...$a){}public function from(...$a){}public function to(...$a){}public function subject(...$a){}public function message(...$a){}public function attach(...$a){}public function send(){throw new LogicException('No SMTP');}}
final class MonthlyWorkerLoader {public function library($name){}}
$workerCi=(object)['email'=>new MonthlyWorkerMail(),'load'=>new MonthlyWorkerLoader()];function &get_instance(){return $GLOBALS['workerCi'];}
$nationalPrefix='monthly_worker_';$nationalPermissions['accounting_send']=true;$nationalOptions['smtp_email']='sender@example.invalid';
$db=new NationalFixtureDatabase();$base=new NationalFixtureModel($db,$nationalTaxId,'');$m=new MonthlyWorkerModel($db,$base);$m->configuration['environment']='2';$m->configuration['provider']['name']='Empresa do fechamento automático';$m->configuration['monthly_closing']=$c;$m->configuration['accounting_recipients']=$recipients;
$db->tables[db_prefix().'staff']=[['staffid'=>7,'active'=>1,'admin'=>1]];
$db->tables[db_prefix().'nfse_nacional_national_documents']=[];
function workerLocal(array $item,int $id):array{$note=new NfseDocument($item['xml']);return ['id'=>$id,'environment'=>'2','status'=>'authorized','access_key'=>$note->accessKey(),'dps_id'=>$note->dpsId(),'draft_json'=>json_encode(['competence'=>$note->dpsText('dCompet')]),'response_enc'=>$GLOBALS['m']->crypto()->encrypt($item['xml']),'fiscal_meta_json'=>'{}'];}
$db->tables[$m->table('documents')]=[workerLocal(nationalNote(101,$nationalTaxId,'11144477735'),101),workerLocal(nationalNote(102,'11144477735',$nationalTaxId),102)];
$sent=[];$spy=function($emails,$zip,$filename,$month,$env,$company)use(&$sent){nationalCheck($company['name']==='Empresa do fechamento automático'&&$company['tax_id']===$GLOBALS['nationalTaxId'],'Cron mensal fornece identidade fiscal da empresa ao e-mail');nationalCheck(str_contains($zip,'Fechamento_NFSe_'.$month.'.pdf'),'E-mail inclui relatório no ZIP');$sent[]=[$emails,$filename,$month,$env];};
$capturedFilters=[];$m->configuration['closing_report']='analytical';
$w=new MonthlyAutomation($m,function()use($m,$spy,&$capturedFilters){return new class($m,$spy,$capturedFilters){
 private $inner;private $captured;
 public function __construct($m,$spy,&$captured){$this->inner=new MonthlyDelivery($m,$spy);$this->captured=&$captured;}
 public function send($f,$hash,$ids){$this->captured[]=$f;return $this->inner->send($f,$hash,$ids);}
 public function resultFor($f,$hash,$ids){return $this->inner->resultFor($f,$hash,$ids);}
};});$at=new DateTimeImmutable('2026-12-01T11:00:00Z');$table=db_prefix().'nfse_nacional_monthly_closings';
$w->run($at->modify('-1 second'));nationalCheck(!$sent&&empty($db->tables[$table]),'Nenhum agendamento antes do vencimento');
$w->run($at);nationalCheck(count($sent)===1&&str_contains($sent[0][1],'Emitidas')&&$sent[0][2]==='2026-11','Primeiro cron envia somente emitidas do mês anterior');
$w->run($at->modify('+1 minute'));nationalCheck(count($sent)===2&&str_contains($sent[1][1],'Recebidas')&&$db->tables[$table][0]['status']==='completed','Segundo cron envia recebidas e conclui sem repetir emitidas');
$m->configuration['closing_report']='synthetic';
$w->run($at->modify('+2 minutes'));nationalCheck(count($sent)===2,'Campanha concluída não reenvia mesmo após mudar modelo do relatório');
nationalCheck(array_column($capturedFilters,'report_type')===['analytical','analytical'],'Automação propaga modelo padrão para cada parte do envio');
$db->tables[$m->table('documents')][]=workerLocal(nationalNote(103,$nationalTaxId,'11144477735'),103);$w->run($at->modify('+3 minutes'));nationalCheck(count($sent)===2,'Novos documentos após conclusão não geram reenvio mensal automático');
// SMTP exception is durable: never try a second message, even after a fresh worker is created.
$db->tables[$table]=[];$db->tables[db_prefix().'nfse_nacional_accounting_deliveries']=[];$calls=0;
$uncertain=new MonthlyAutomation($m,function()use($m,&$calls){return new MonthlyDelivery($m,function()use(&$calls){$calls++;throw new RuntimeException('private SMTP exception');});});
$uncertain->run($at);$uncertain->run($at->modify('+1 hour'));nationalCheck($calls===1&&$db->tables[$table][0]['status']==='uncertain','SMTP inconclusivo não reenvia nem envia segunda parte');
// Empty competence produces a completed local campaign, without an SMTP attempt.
$db->tables[$table]=[];$db->tables[db_prefix().'nfse_nacional_accounting_deliveries']=[];$local=$db->tables[$m->table('documents')];$db->tables[$m->table('documents')]=[];
$w->run($at);nationalCheck(count($sent)===2&&$db->tables[$table][0]['status']==='completed'&&!$db->tables[db_prefix().'nfse_nacional_accounting_deliveries'],'Mês sem notas não envia pacote vazio');
$db->tables[$m->table('documents')]=$local;$db->tables[$table]=[];
$m->configuration['monthly_closing']['sync_before']='1';$w->run($at);nationalCheck(count($sent)===2&&$db->tables[$table][0]['status']==='waiting','Sincronização prévia agenda consulta e bloqueia envio prematuro');
$syncTable=db_prefix().'nfse_nacional_sync_runs';$db->tables[$syncTable][0]['status']='completed';$db->tables[$syncTable][0]['updated_at']='2026-12-01 11:01:00';$w->run($at->modify('+2 minutes'));nationalCheck(count($sent)===3,'Sincronização concluída libera primeiro envio');
// Reconfiguring recipients while separate messages are pending never switches the destination silently.
$m->configuration['accounting_recipients'][0]['email']='changed@example.invalid';$w->run($at->modify('+3 minutes'));nationalCheck(count($sent)===3&&$db->tables[$table][0]['status']==='blocked','Mudança de destinatário após primeiro envio impede destino inesperado');
$m->configuration['accounting_recipients']=$recipients;$m->configuration['monthly_closing']['sync_before']='0';$db->tables[$table]=[];$db->tables[db_prefix().'nfse_nacional_accounting_deliveries']=[];
$beforeModelChange=count($sent);$w->run($at);$m->configuration['closing_report']='analytical';$w->run($at->modify('+1 minute'));
nationalCheck(count($sent)===$beforeModelChange+1&&$db->tables[$table][0]['status']==='blocked','Alterar modelo após primeiro pacote não mistura relatórios na segunda parte');
$db->tables[$table]=[];$db->tables[db_prefix().'staff'][0]['active']=0;$w->run($at);nationalCheck(empty($db->tables[$table]),'Administrador desativado perde delegação');
nationalCheck(AutomationContext::current()===null&&!$m->keys,'Contexto e locks liberados ao final');
echo 'OK: '.$checks." verificações de agenda mensal, virada do mês/ano, fuso, dois envios, destinatários, XML/PDF, sincronização, idempotência e SMTP inconclusivo. Sem e-mail ou API externos.\n";
