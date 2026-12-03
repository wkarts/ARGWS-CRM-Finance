<?php
declare(strict_types=1);
require __DIR__ . '/national_service_test.php';
use NfseNacional\{SyncQueue,Config,NationalRepository,AutomationContext};
$nationalPrefix='resume_';$nationalTaxId='11222333000181';
$db=new NationalFixtureDatabase();$m=new NationalFixtureModel($db,$nationalTaxId,'');$m->configuration['environment']='2';
$q=new SyncQueue($m);$table=db_prefix().'nfse_nacional_sync_runs';$syncTable=db_prefix().'nfse_nacional_national_sync';
$q->start('2','period','2026-11-01','2026-11-30');
$db->tables[$syncTable]=[['issuer_tax_id'=>$nationalTaxId,'environment'=>'2','last_nsu'=>'900','processed_count'=>88,'batch_count'=>3,'last_synced_at'=>null,'next_sync_at'=>null]];
$before=$q->state('2');$q->start('2','period');$after=$q->state('2');
nationalCheck($after['date_from']==='2026-11-01'&&$after['date_to']==='2026-11-30','Retomar com ambas as datas ausentes recupera o período salvo');
nationalCheck($after['processed']===$before['processed']&&$after['batches']===$before['batches']&&(new NationalRepository($m))->state('2')['last_nsu']==='900','Retomada não reinicia NSU ou contadores');
foreach ([['2026-11-01',''],['','2026-11-30'],['2026-11-31','2026-11-30']] as [$from,$to]) { nationalReject(fn()=>$q->start('2','period',$from,$to),'Período incompleto/inválido não mistura valores novos e antigos'); }
$db->tables[$table][0]['status']='completed';nationalReject(fn()=>$q->start('2','period'),'Período novo precisa de datas explícitas');
$q->start('2','period','2026-10-01','2026-10-31');nationalCheck($q->state('2')['date_from']==='2026-10-01','Seleção explícita de outro período continua funcionando');
$db->tables[db_prefix().'staff']=[['staffid'=>7,'active'=>1,'admin'=>1]];
$m->configuration['national_sync_schedule']=['enabled'=>'0','interval_minutes'=>'120','staff_id'=>'7'];
$db->tables[$table][0]['status']='completed';$snapshot=$db->tables;$q->schedule();nationalCheck($db->tables===$snapshot,'Padrão desabilitado não agenda consultas');
$m->configuration['national_sync_schedule']['enabled']='1';
$db->tables[$syncTable][0]['last_synced_at']=gmdate('Y-m-d H:i:s',time()-3600);$q->schedule();nationalCheck($q->state('2')['status']==='completed','Intervalo configurado não permite consulta antecipada');
$db->tables[$syncTable][0]['last_synced_at']=gmdate('Y-m-d H:i:s',time()-7201);
$db->tables[$syncTable][0]['next_sync_at']=gmdate('Y-m-d H:i:s',time()+3600);$q->schedule();nationalCheck($q->state('2')['status']==='completed','Pausa do ADN prevalece sobre intervalo vencido');
$db->tables[$syncTable][0]['next_sync_at']=null;$q->schedule();$scheduled=$q->state('2');
nationalCheck($scheduled['status']==='pending'&&$scheduled['mode']==='full'&&$scheduled['staff_id']===7,'Cron agenda nova consulta no ambiente ativo com responsável persistido');
$scheduledBefore=$db->tables[$table];$q->schedule();nationalCheck($db->tables[$table]===$scheduledBefore,'Cron não substitui execução em andamento');
$db->tables[$table][0]['status']='completed';$db->tables[db_prefix().'staff'][0]['active']=0;$q->schedule();nationalCheck($q->state('2')['status']==='completed','Usuário desativado não conserva delegação automática');
nationalCheck(AutomationContext::current()===null,'Contexto automático é encerrado');
$settings=Config::sanitize(['national_sync_schedule'=>['enabled'=>'1','interval_minutes'=>'15']]);nationalCheck($settings['national_sync_schedule']['interval_minutes']==='15'&&$settings['national_sync_schedule']['staff_id']==='0','Configuração aceita intervalo e não recebe identidade do navegador');
foreach ([['enabled'=>'1','interval_minutes'=>'0'],['enabled'=>'1','interval_minutes'=>'10081'],['enabled'=>'1','interval_minutes'=>'60','staff_id'=>'99']] as $bad) {nationalReject(fn()=>Config::sanitize(['national_sync_schedule'=>$bad]),'Configuração inválida ou identidade forjada rejeitada');}
echo "OK: retomada, cursor, intervalo, cooldown e isolamento do cron verificados.\n";
