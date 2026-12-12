<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ini_set('memory_limit', '1024M');
ob_start(); try { require __DIR__ . '/monthly_package_test.php'; } finally { ob_end_clean(); }
use NfseNacional\{PackageQueue,MonthlyPackage,MonthlyDelivery,NationalRepository,Crypto,Config,NfseDocument};
$checks = 0;
/** Reuse the transactional CI adapter, adding explicit string job IDs and independent named locks. */
final class PackageTestDb {
    public NationalFixtureDatabase $inner; public bool $save_queries = false; public bool $db_debug = false;
    public function __construct() { $this->inner = new NationalFixtureDatabase(); }
    public function __call($name, $args) { $result = $this->inner->$name(...$args); return $result === $this->inner ? $this : $result; }
    public function delete($table) { $ids = array_column($this->inner->get($table)->result_array(), 'id'); $this->inner->tables[$table] = array_values(array_filter($this->inner->tables[$table] ?? [], fn($row) => !in_array($row['id'], $ids, true))); return true; }
    public function insert($table, $row) {
        $ids = [];
        if (str_ends_with($table, '_package_jobs')) { foreach ($this->inner->tables[$table] ?? [] as $key => $prior) { $ids[$key] = $prior['id']; $this->inner->tables[$table][$key]['id'] = $key + 1; } }
        $ok = $this->inner->insert($table, $row);
        foreach ($ids as $key => $id) { $this->inner->tables[$table][$key]['id'] = $id; }
        if ($ok && str_ends_with($table, '_package_jobs')) { $last = array_key_last($this->inner->tables[$table]); $this->inner->tables[$table][$last]['id'] = $row['id']; }
        return $ok;
    }
}
final class PackageTestModel {
    public array $configuration; private array $locks = [];
    public function __construct(public PackageTestDb $db) { $this->configuration = Config::defaults(); $this->configuration['provider']['tax_id'] = $GLOBALS['nationalTaxId']; }
    public function settings() { return $this->configuration; }
    public function crypto() { return new Crypto(str_repeat('package-test-key-',3), nfse_nacional_scope()); }
    public function table($suffix) { return db_prefix().'nfse_nacional_'.$suffix; }
    public function lock($key,$fn) { if (isset($this->locks[$key])) { throw new RuntimeException('Locked'); } $this->locks[$key]=true; try { return $fn(); } finally { unset($this->locks[$key]); } }
}
function packageArchiveHash(array $rows): string { $hash=hash_init('sha256');foreach($rows as $row){hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR));}return hash_final($hash); }
function packageComplete(PackageQueue $queue, string $id): array {
    for ($i=0;$i<100;++$i) { $job=$queue->process($id); if (!in_array($job['status'],['national','local','building','sending'],true)) { return $job; } }
    throw new RuntimeException('Job did not finish');
}
$db = new PackageTestDb(); $model = new PackageTestModel($db); $nationalPermissions['accounting_send']=true;
$model->configuration['accounting_recipients']=[['id'=>'1111111111111111','name'=>'Contabilidade','email'=>'conta@example.invalid']];
$nationalOptions['smtp_email']='remetente@example.invalid';
$table=db_prefix().'nfse_nacional_national_documents'; $local=$model->table('documents'); $sync=db_prefix().'nfse_nacional_national_sync';
$db->inner->tables[$local]=[];$db->inner->tables[$sync]=[['issuer_tax_id'=>$nationalTaxId,'environment'=>'2','last_nsu'=>'20750','processed_count'=>20750,'batch_count'=>415]];
$hashes=[];$uncompressed=0;
for($i=1;$i<=1101;++$i){
 $item=nationalNote($i,$nationalTaxId,'52998224725');
 $item['xml']=str_replace('</NFSe>','<!--'.str_repeat('HISTORICO',12288).'--></NFSe>',$item['xml']);
 $note=new NfseDocument($item['xml']);$uncompressed+=strlen($item['xml']);$hashes[$item['access_key']]=hash('sha256',$item['xml']);
 $db->inner->tables[$table][]=['id'=>$i,'issuer_tax_id'=>$nationalTaxId,'environment'=>'2','direction'=>'issued','access_key'=>$item['access_key'],'dps_id'=>$note->dpsId(),'nfse_number'=>(string)$i,
 'competence'=>'2026-11-10','issued_at'=>'2026-12-01 00:01:00','status'=>'authorized','xml_enc'=>$model->crypto()->encrypt($item['xml']),'xml_hash'=>hash('sha256',$item['xml']),
 'fiscal_meta_json'=>'{}','cancellation_event_enc'=>null];
}
unset($item,$note);
$original=packageArchiveHash($db->inner->tables[$table]);$syncBefore=$db->inner->tables[$sync];
$filters=['environment'=>'2','month'=>'2026-11','direction'=>'issued','format'=>'xml','report_type'=>'synthetic'];
$sent=[];$delivery=new MonthlyDelivery($model,function($emails,$bytes,$name)use(&$sent){$sent[]=$name;});
$queue=new PackageQueue($model,null,$delivery);$initial=$queue->start($filters);$id=$initial['id'];
nationalCheck($queue->start($filters)['id']===$id,'POST repetido retoma preparação existente');
nationalReject(fn()=>$queue->download($id,1),'nenhum pacote incompleto é disponibilizado');
$ready=packageComplete($queue,$id);
nationalCheck($ready['status']==='ready'&&$ready['documents']===1101&&$ready['prepared']===1101,'mais de mil notas preparadas sem truncamento: '.json_encode($ready));
nationalCheck($uncompressed>104857600&&count($ready['parts'])>1,'mais de 100 MB originais divididos em partes');
$seen=[];
foreach($ready['parts'] as $part){
 $payload=$queue->download($id,(int)$part['part_number']);nationalCheck(strlen($payload['bytes'])<=5242880,'parte limitada a 5 MB');
 $files=monthlyReadZip($payload['bytes']);nationalCheck(isset($files['manifesto.csv'],$files['Fechamento_NFSe_2026-11.pdf']),'cada parte possui manifesto e fechamento');
 foreach($files as $name=>$xml){if(preg_match('/NFSe-([0-9A-Z]{50})\.xml$/D',$name,$m)){nationalCheck(!isset($seen[$m[1]])&&hash('sha256',$xml)===$hashes[$m[1]],'XML original sem duplicidade');$seen[$m[1]]=true;}}
 unset($payload,$files);
}
nationalCheck(count($seen)===1101,'união de todas as partes contém todas as notas');
$queue->send($id,['1111111111111111']);$result=packageComplete($queue,$id);
nationalCheck($result['status']==='sent'&&count($sent)===count($ready['parts']),'uma mensagem aceita por parte');
$queue->send($id,['1111111111111111']);$queue->process($id);nationalCheck(count($sent)===count($ready['parts']),'retomar envio confirmado não repete SMTP');
// A worker dies after durable SMTP acceptance but before the job cursor is updated.
$db->inner->tables[db_prefix().'nfse_nacional_package_jobs'][0]['status']='sending';$db->inner->tables[db_prefix().'nfse_nacional_package_jobs'][0]['sent_count']=0;
$result=packageComplete($queue,$id);nationalCheck($result['status']==='sent'&&count($sent)===count($ready['parts']),'histórico SMTP recupera confirmação sem novo envio');
nationalCheck($db->inner->tables[$sync]===$syncBefore&&packageArchiveHash($db->inner->tables[$table])===$original,'pacote/envio não altera notas nem NSU confirmado');
// Ownership and company checks happen before returning any bytes.
$db->inner->tables[db_prefix().'nfse_nacional_package_jobs'][0]['staff_id']=999;
nationalReject(fn()=>$queue->download($id,1),'outro proprietário não baixa pacote');
$db->inner->tables[db_prefix().'nfse_nacional_package_jobs'][0]['staff_id']=7;
$nationalPermissions['report_export']=false;nationalReject(fn()=>$queue->download($id,1),'permissão de exportação revalidada');$nationalPermissions['report_export']=true;
$oldPrefix=$nationalPrefix;$nationalPrefix='other_company_';nationalReject(fn()=>$queue->download($id,1),'troca de empresa bloqueia instância antiga');$nationalPrefix=$oldPrefix;
// Preparation transaction failure cannot create a silent partial package.
$other=$queue->start(array_replace($filters,['direction'=>'both']));$db->inner->failWriteAfter=0;$failed=$queue->process($other['id']);
nationalCheck($failed['status']==='failed'&&$failed['documents']===0&&$failed['parts']===[],'falha de gravação faz rollback da etapa');
// A real SMTP ambiguity blocks further sends; original downloaded files remain available.
$smallDb=new PackageTestDb();$small=new PackageTestModel($smallDb);$small->configuration=$model->configuration;
$smallDb->inner->tables[$table]=array_slice($db->inner->tables[$table],0,3);$smallDb->inner->tables[$local]=[];
$attempts=0;$uncertain=new MonthlyDelivery($small,function()use(&$attempts){++$attempts;throw new RuntimeException('SMTP AMBIGUOUS');});
$smallQueue=new PackageQueue($small,null,$uncertain);$s=$smallQueue->start($filters);$s=packageComplete($smallQueue,$s['id']);$smallQueue->send($s['id'],['1111111111111111']);$s=$smallQueue->process($s['id']);
nationalCheck($s['status']==='blocked'&&$attempts===1,'SMTP sem confirmação é bloqueado');
$smallQueue->process($s['id']);nationalCheck($attempts===1&&strlen($smallQueue->download($s['id'],1)['bytes'])>0,'parte segue disponível sem repetição de SMTP');
// Two parts: first accepted, second ambiguous; never resend the first or retry the second.
$partialDb = new PackageTestDb(); $partialModel = new PackageTestModel($partialDb); $partialModel->configuration = $model->configuration;
$partialDb->inner->tables = $db->inner->tables;
$jobsTable = db_prefix().'nfse_nacional_package_jobs'; $partsTable = db_prefix().'nfse_nacional_package_parts';
$partialDb->inner->tables[$jobsTable] = [array_replace($partialDb->inner->tables[$jobsTable][0], ['status'=>'ready','sent_count'=>0,'recipients_enc'=>null])];
$partialDb->inner->tables[db_prefix().'nfse_nacional_accounting_deliveries'] = [];
$tries=0;$partialDelivery=new MonthlyDelivery($partialModel,function()use(&$tries){if(++$tries===2){throw new RuntimeException('Ambiguous second message');}});
$partialQueue=new PackageQueue($partialModel,null,$partialDelivery);$partialQueue->send($id,['1111111111111111']);
$first=$partialQueue->process($id);$second=$partialQueue->process($id);$partialQueue->process($id);
nationalCheck($first['sent']===1&&$second['status']==='blocked'&&$second['sent']===1&&$tries===2,'aceitação parcial não perde confirmação nem repete mensagens');
// Native cron continues only an active authorized owner, then expires only temporary data.
$smallDb->inner->tables[db_prefix().'staff']=[['staffid'=>7,'active'=>0,'admin'=>0]];
$smallDb->inner->tables[db_prefix().'staffpermissions']=[['staff_id'=>7,'feature'=>'nfse_nacional','capability'=>'view'],['staff_id'=>7,'feature'=>'nfse_nacional','capability'=>'report_package']];
$new=$smallQueue->start($filters,true);$smallQueue->cron();nationalCheck($smallQueue->progress($new['id'])['status']==='national','cron não executa usuário inativo');
$smallDb->inner->tables[db_prefix().'staff'][0]['active']=1;$smallQueue->cron();nationalCheck($smallQueue->progress($new['id'])['status']!=='national','cron autorizado continua preparação');
$archiveBefore=packageArchiveHash($smallDb->inner->tables[$table]);$deliveryBefore=$smallDb->inner->tables[db_prefix().'nfse_nacional_accounting_deliveries'];
foreach($smallDb->inner->tables[$jobsTable] as &$job){$job['expires_at']='2000-01-01 00:00:00';}unset($job);
$smallQueue->cron();nationalCheck($smallDb->inner->tables[$jobsTable]===[]&&packageArchiveHash($smallDb->inner->tables[$table])===$archiveBefore&&$smallDb->inner->tables[db_prefix().'nfse_nacional_accounting_deliveries']===$deliveryBefore,'expiração remove só temporários, preserva notas e histórico SMTP');
// Verify actual compressed size splitting before any attempt, with a bounded PDF renderer spy.
$pdfDb = new PackageTestDb(); $pdfModel = new PackageTestModel($pdfDb); $pdfModel->configuration=$model->configuration;
$pdfDb->inner->tables[$table]=array_slice($db->inner->tables[$table],0,8);$pdfDb->inner->tables[$local]=[];
$pdfPackage=new MonthlyPackage($pdfModel,null,static fn()=>'%PDF-1.4\n'.random_bytes(1048576));
$pdfQueue=new PackageQueue($pdfModel,$pdfPackage);$pdfJob=$pdfQueue->start(array_replace($filters,['format'=>'both']));$pdfJob=packageComplete($pdfQueue,$pdfJob['id']);
nationalCheck($pdfJob['status']==='ready'&&count($pdfJob['parts'])===2&&array_sum(array_column($pdfJob['parts'],'document_count'))===8,'partes com PDF são reduzidas pelo tamanho real sem perder notas');
foreach($pdfJob['parts'] as $part){nationalCheck($part['byte_size']<=5242880,'limite comprimido de 5 MB efetivo');}
$chunksTable=db_prefix().'nfse_nacional_package_chunks';
foreach($pdfDb->inner->tables[$chunksTable] as $chunk){nationalCheck(strlen($chunk['payload_enc'])<1048576,'gravação SQL individual abaixo de 1 MB');}
$downloaded=$pdfQueue->download($pdfJob['id'],1);nationalCheck(strlen($downloaded['bytes'])>3000000,'download reconstitui parte grande dos blocos cifrados');
$originalChunk=$pdfDb->inner->tables[$chunksTable][0];array_shift($pdfDb->inner->tables[$chunksTable]);
nationalReject(fn()=>$pdfQueue->download($pdfJob['id'],1),'bloco ausente nunca vira ZIP parcial');
array_unshift($pdfDb->inner->tables[$chunksTable],$originalChunk);
// Scheduled large competence switches to the same durable queue before any SMTP attempt.
$autoDb = new PackageTestDb(); $auto = new PackageTestModel($autoDb); $auto->configuration = $model->configuration;
$auto->configuration['environment'] = '2';
$schedule = \NfseNacional\MonthlySchedule::defaults();
$schedule = \NfseNacional\MonthlySchedule::sanitize(['enabled'=>'1','recipient_ids'=>['1111111111111111'],'direction'=>'issued','format'=>'xml','sync_before'=>'0'], $schedule, $auto->configuration['accounting_recipients']);
$schedule['staff_id']='7';$schedule['environment']='2';$schedule['active_from']='2026-12';$auto->configuration['monthly_closing']=$schedule;
$autoDb->inner->tables[db_prefix().'staff']=[['staffid'=>7,'active'=>1,'admin'=>1]];
$autoDb->inner->tables[$table]=array_slice($db->inner->tables[$table],0,101);$autoDb->inner->tables[$local]=[];
$worker = new \NfseNacional\MonthlyAutomation($auto); $at = new DateTimeImmutable('2026-12-01T11:00:00Z');
$worker->run($at);
$campaign = $autoDb->inner->tables[db_prefix().'nfse_nacional_monthly_closings'][0];$plan=json_decode($campaign['plan_json'],true);
nationalCheck(!empty($plan[0]['package_job_id'])&&$campaign['status']==='pending','agendamento de grande volume prepara por partes e mantém campanha pendente');
$auto->configuration['monthly_closing']['enabled']='0';
$autoQueue = new PackageQueue($auto); $stopped=$autoQueue->process($plan[0]['package_job_id']);
nationalCheck(in_array($stopped['status'],['failed','blocked'],true)&&empty($autoDb->inner->tables[db_prefix().'nfse_nacional_accounting_deliveries']),'revogar delegação impede novos envios da fila');
echo "OK: $checks verificações; 1101 notas, $uncompressed bytes originais, ".count($ready['parts'])." partes, XML íntegro e NSU preservado.\n";
