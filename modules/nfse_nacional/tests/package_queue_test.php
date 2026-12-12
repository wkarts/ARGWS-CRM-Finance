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
// A complete part becomes downloadable while later parts are still being built.
$partial=null;
for($step=0;$step<100;++$step){$partial=$queue->process($id);if($partial['parts']){break;}}
nationalCheck($partial['status']==='building'&&$partial['prepared']<1101,'primeira parte pronta antes do fim da preparação');
nationalCheck($partial['summary']===['total'=>1101,'issued'=>1101,'received'=>0,'cancelled'=>0,'local'=>0,'national'=>1101],'conferência usa a seleção inteira, não apenas as notas empacotadas');
$partialZip=$queue->download($id,1);$partialFiles=monthlyReadZip($partialZip['bytes']);
nationalCheck(!str_contains($partialZip['filename'],'_de'),'parte pronta não anuncia total final durante preparação');
nationalCheck($queue->closing($id,1)['bytes']===$partialFiles['Fechamento_NFSe_2026-11.pdf'],'PDF é exatamente o fechamento contido na parte pronta');
nationalReject(fn()=>$queue->download($id,999),'parte não preparada permanece indisponível');
$db->inner->tables[db_prefix().'nfse_nacional_package_jobs'][0]['status']='failed';
nationalCheck($queue->closing($id,1)['bytes']===$partialFiles['Fechamento_NFSe_2026-11.pdf'],'falha posterior preserva relatório da parte concluída');
$db->inner->tables[db_prefix().'nfse_nacional_package_jobs'][0]['status']='building';
unset($partialZip,$partialFiles);
nationalReject(fn()=>$queue->downloadComplete($id),'download completo não entrega parte durante preparação');
$ready=packageComplete($queue,$id);
nationalCheck($ready['status']==='ready'&&$ready['documents']===1101&&$ready['prepared']===1101,'mais de mil notas preparadas sem truncamento: '.json_encode($ready));
nationalCheck($uncompressed>104857600&&count($ready['parts'])>1,'mais de 100 MB originais divididos em partes');
// One ZIP, one manifest and one closing for all 1101 notes, even above 100 MB raw.
$whole=$queue->downloadComplete($id);
try {
 nationalCheck(isset($whole['path'])&&!isset($whole['bytes']),'pacote completo usa arquivo privado para streaming');
 nationalCheck((fileperms($whole['path'])&0777)===0600,'arquivo temporário restrito ao processo');
 nationalCheck(!str_contains($whole['filename'],'_Parte'),'nome do download único sem numeração de parte');
 $allFiles=monthlyReadZip(file_get_contents($whole['path']));$allKeys=[];
 foreach($allFiles as $name=>$bytes){if(preg_match('/NFSe-([0-9A-Z]{50})\.xml$/D',$name,$m)){nationalCheck(hash('sha256',$bytes)===$hashes[$m[1]],'download único preserva XML original');$allKeys[]=$m[1];}}
 nationalCheck(count($allKeys)===1101&&count(array_unique($allKeys))===1101,'pacote único contém todas as notas sem duplicação');
 nationalCheck(count(array_filter(array_keys($allFiles),fn($name)=>str_ends_with($name,'.zip')))===0,'nenhum ZIP de partes dentro do pacote');
 nationalCheck(count(array_filter(array_keys($allFiles),fn($name)=>str_starts_with($name,'Fechamento_')))===1,'um fechamento dentro do ZIP');
 $completeReport=$queue->downloadComplete($id,true);
 $pdfPath=tempnam(sys_get_temp_dir(),'nfse_complete_pdf_');
 try {
  file_put_contents($pdfPath,$completeReport['bytes']);
  exec('pdftotext -layout '.escapeshellarg($pdfPath).' -',$pdfLines,$pdfExit);
  nationalCheck($pdfExit===0&&str_contains(implode("\n",$pdfLines),'1101 documentos únicos'),'PDF completo totaliza todas as 1101 notas');
 } finally {unlink($pdfPath);}
 unset($allFiles,$completeReport);
} finally {unlink($whole['path']);}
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
nationalReject(fn()=>$queue->closing($id,1),'outro proprietário não baixa fechamento');
nationalReject(fn()=>$queue->downloadComplete($id),'outro proprietário não baixa pacote completo');
nationalReject(fn()=>$queue->downloadComplete($id,true),'outro proprietário não baixa fechamento completo');
$db->inner->tables[db_prefix().'nfse_nacional_package_jobs'][0]['staff_id']=7;
$nationalPermissions['report_export']=false;nationalReject(fn()=>$queue->downloadComplete($id,true),'relatório completo exige exportação');nationalReject(fn()=>$queue->closing($id,1),'fechamento exige permissão de exportação');nationalReject(fn()=>$queue->download($id,1),'permissão de exportação revalidada');$nationalPermissions['report_export']=true;
$oldPrefix=$nationalPrefix;$nationalPrefix='other_company_';nationalReject(fn()=>$queue->download($id,1),'troca de empresa bloqueia instância antiga');nationalReject(fn()=>$queue->closing($id,1),'troca de empresa também bloqueia fechamento');$nationalPrefix=$oldPrefix;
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
$pdfRenderCount=0;
$pdfPackage=new MonthlyPackage($pdfModel,null,static function()use(&$pdfRenderCount){++$pdfRenderCount;return '%PDF-1.4\n'.random_bytes(1048576);});
$pdfQueue=new PackageQueue($pdfModel,$pdfPackage);$pdfJob=$pdfQueue->start(array_replace($filters,['format'=>'both']));$pdfJob=packageComplete($pdfQueue,$pdfJob['id']);
nationalCheck($pdfJob['status']==='ready'&&count($pdfJob['parts'])===2&&array_sum(array_column($pdfJob['parts'],'document_count'))===8,'partes com PDF são reduzidas pelo tamanho real sem perder notas');
foreach($pdfJob['parts'] as $part){nationalCheck($part['byte_size']<=5242880,'limite comprimido de 5 MB efetivo');}
$renderCountBeforeDownload=$pdfRenderCount;
$pdfWhole=$pdfQueue->downloadComplete($pdfJob['id']);
nationalCheck($pdfRenderCount===$renderCountBeforeDownload&&$pdfRenderCount===8,'download único reutiliza todos os DANFSe preparados sem renderizar novamente');
try {
 $pdfFiles=monthlyReadZip(file_get_contents($pdfWhole['path']));
 nationalCheck(filesize($pdfWhole['path'])>5242880,'ZIP único ultrapassa 5 MB sem fragmentar download');
 nationalCheck(count(array_filter(array_keys($pdfFiles),fn($name)=>str_contains($name,'/NFSe-')&&str_ends_with($name,'.pdf')))===8,'todos os DANFSe no mesmo ZIP');
 unset($pdfFiles);
} finally {unlink($pdfWhole['path']);}
$chunksTable=db_prefix().'nfse_nacional_package_chunks';
foreach($pdfDb->inner->tables[$chunksTable] as $chunk){nationalCheck(strlen($chunk['payload_enc'])<1048576,'gravação SQL individual abaixo de 1 MB');}
$downloaded=$pdfQueue->download($pdfJob['id'],1);nationalCheck(strlen($downloaded['bytes'])>3000000,'download reconstitui parte grande dos blocos cifrados');
$originalChunk=$pdfDb->inner->tables[$chunksTable][0];array_shift($pdfDb->inner->tables[$chunksTable]);
nationalReject(fn()=>$pdfQueue->download($pdfJob['id'],1),'bloco ausente nunca vira ZIP parcial');
nationalReject(fn()=>$pdfQueue->closing($pdfJob['id'],1),'bloco ausente impede extração de relatório');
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
// Exercise the actual GET controller with the prepared archive and its embedded report.
class AdminController { public $input; public $output; }
function access_denied($name) { throw new RuntimeException('DENIED',403); }
function show_error($message,$status) { throw new RuntimeException($message,$status); }
function html_escape($value) { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
// National fixtures already provide the CRM permission/scope helpers. Load the production
// controller unchanged except for its two bootstrap includes, avoiding duplicate globals.
$controllerSource=file_get_contents(dirname(__DIR__).'/controllers/Nfse_nacional.php');
$controllerSource=str_replace(["require_once __DIR__ . '/../autoload.php';","require_once __DIR__ . '/../helpers/nfse_nacional_helper.php';"],'',$controllerSource);
eval('?>'.$controllerSource);
function packageDownloadController($model,array $fields,string $method='GET') {
    $controller=(new ReflectionClass(Nfse_nacional::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Nfse_nacional::class,'fiscal'))->setValue($controller,$model);
    $controller->input=new class($fields,$method) {
        public function __construct(private array $fields,private string $verb) {}
        public function get($key) { return $this->fields[$key]??null; }
        public function method() { return $this->verb; }
    };
    $controller->output=new class {
        public string $type='';public string $bytes='';public array $headers=[];
        public function set_content_type($type) {$this->type=$type;return $this;}
        public function set_header($header) {$this->headers[]=$header;return $this;}
        public function set_output($bytes) {$this->bytes=$bytes;return $this;}
    };
    $controller->package_download();return $controller->output;
}
$completeResponse=packageDownloadController($pdfModel,['job_id'=>$pdfJob['id'],'kind'=>'pdf']);
nationalCheck($completeResponse->type==='application/pdf'&&str_starts_with($completeResponse->bytes,'%PDF-'),'controller entrega fechamento completo sem parâmetro de parte');
$fields=['job_id'=>$pdfJob['id'],'part'=>'1'];
foreach([''=>'application/zip','zip'=>'application/zip','pdf'=>'application/pdf'] as $kind=>$mime){
    $response=packageDownloadController($pdfModel,$fields+['kind'=>$kind]);
    $expected=$kind==='pdf'?$pdfQueue->closing($pdfJob['id'],1):$pdfQueue->download($pdfJob['id'],1);
    nationalCheck($response->type===$mime&&$response->bytes===$expected['bytes'],'controller entrega o formato solicitado byte a byte');
    nationalCheck(in_array('Cache-Control: private, no-store',$response->headers,true)&&in_array('X-Content-Type-Options: nosniff',$response->headers,true)&&in_array('Content-Length: '.strlen($expected['bytes']),$response->headers,true),'download privado com tamanho e tipo corretos');
}
foreach([['kind'=>'html'],['kind'=>['pdf']],['part'=>'0'],['part'=>'1/../../secret']] as $invalid){
    nationalReject(fn()=>packageDownloadController($pdfModel,array_replace($fields,$invalid)),'parâmetro inválido não gera download');
}
nationalReject(fn()=>packageDownloadController($pdfModel,$fields,'POST'),'rota de download aceita apenas GET');
$nationalPermissions['report_export']=false;
nationalReject(fn()=>packageDownloadController($pdfModel,$fields+['kind'=>'pdf']),'controller também exige exportação para PDF');
$nationalPermissions['report_export']=true;
echo "OK: $checks verificações; 1101 notas, $uncompressed bytes originais, ".count($ready['parts'])." partes, XML íntegro e NSU preservado.\n";
