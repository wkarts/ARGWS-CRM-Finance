<?php
declare(strict_types=1);
namespace NfseNacional;

/** One durable campaign per company/environment/competence; SMTP ambiguity is never retried. */
final class MonthlyAutomation
{
    private string $prefix;
    private \Closure $deliveryFactory;
    public function __construct(private $model,?callable $deliveryFactory=null)
    {
        $this->prefix=db_prefix();$this->deliveryFactory=$deliveryFactory?\Closure::fromCallable($deliveryFactory):fn()=>new MonthlyDelivery($this->model);
    }
    public static function schema(): array
    {
        return ['monthly_closings'=>"id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, issuer_tax_id VARCHAR(14) NOT NULL,
            environment CHAR(1) NOT NULL, scope CHAR(64) NOT NULL, month CHAR(7) NOT NULL, config_hash CHAR(64) NOT NULL,
            plan_json LONGTEXT NOT NULL, staff_id INT NOT NULL, status VARCHAR(20) NOT NULL, failures INT NOT NULL DEFAULT 0,
            sync_requested_at DATETIME NULL, next_run_at DATETIME NOT NULL, last_error TEXT NULL,
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, completed_at DATETIME NULL,
            PRIMARY KEY(id), UNIQUE KEY monthly_identity(issuer_tax_id,environment,month), KEY pending(status,next_run_at)"];
    }
    private function table(): string
    {
        if($this->prefix!==db_prefix()){throw new \RuntimeException('A empresa do fechamento mudou.');}
        return $this->prefix.'nfse_nacional_monthly_closings';
    }
    public function run(?\DateTimeImmutable $now=null): void
    {
        $now??=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
        $settings=$this->model->settings();$c=$settings['monthly_closing']??MonthlySchedule::defaults();
        $period=MonthlySchedule::period($c,$now);if(($c['enabled']??'0')!=='1'){return;}
        $issuer=Config::taxId($settings['provider']['tax_id']);if(!Validator::taxId($issuer)||$c['environment']!==$settings['environment']){return;}
        $pending=$this->model->db->where('issuer_tax_id',$issuer)->where('environment',$c['environment'])->where('scope',nfse_nacional_scope())->where_in('status',['pending','waiting'])->order_by('id','asc')->limit(1)->get($this->table())->row_array();
        if($pending){$period=['month'=>$pending['month']];}if(!$period){return;}
        $staff=(int)$c['staff_id'];$actor=$this->model->db->where('staffid',$staff)->where('active',1)->get(db_prefix().'staff')->row_array();
        // Only an active administrator may own this monthly delegation. UI cannot set staff_id.
        if(!$actor||empty($actor['admin'])){return;}
        $context=['kind'=>'monthly_accounting','scope'=>nfse_nacional_scope(),'staff_id'=>$staff,'invoice_id'=>0,'client_id'=>0,
            'company_id'=>(defined('PME_CONTEXT_READY')&&PME_CONTEXT_READY===true)?(string)$GLOBALS['pme_context']->companyId:'standalone',
            'organization_id'=>(defined('PME_CONTEXT_READY')&&PME_CONTEXT_READY===true)?(string)($GLOBALS['pme_context']->organizationId??''):''];
        AutomationContext::run($context,function()use($settings,$c,$period,$issuer,$staff,$now){
            $this->model->lock('monthly-closing:'.$issuer.':'.$c['environment'].':'.$period['month'],function()use($settings,$c,$period,$issuer,$staff,$now){
                $repo=new NationalRepository($this->model);if($repo->contextTaxId()!==$issuer){throw new \RuntimeException('Emitente do fechamento alterado.');}
                $stamp=$now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                $run=$this->model->db->where('issuer_tax_id',$issuer)->where('environment',$c['environment'])->where('month',$period['month'])->where('scope',nfse_nacional_scope())->get($this->table())->row_array();
                if($run&&in_array($run['status'],['completed','uncertain'],true)){return;}
                try{$c=MonthlySchedule::sanitize(array_intersect_key($c,array_flip(['enabled','day','time','timezone','direction','format','sync_before','recipient_ids'])),$c,$settings['accounting_recipients']);}
                catch(\Throwable $e){if($run){$this->write($run,['status'=>'blocked','last_error'=>'Revise os destinatários do fechamento nas configurações.'],$stamp);}return;}
                $hash=MonthlySchedule::identity($c,$settings['accounting_recipients'],$settings['closing_report']??'synthetic');
                if(!$run){
                    $parts=[];foreach($c['direction']==='separate'?['issued','received']:[$c['direction']] as $direction){$parts[]=['direction'=>$direction,'status'=>'pending','fingerprint'=>'','delivery_id'=>0];}
                    $run=['issuer_tax_id'=>$issuer,'environment'=>$c['environment'],'scope'=>nfse_nacional_scope(),'month'=>$period['month'],
                        'config_hash'=>$hash,'plan_json'=>json_encode($parts,JSON_THROW_ON_ERROR),'staff_id'=>$staff,'status'=>'pending','failures'=>0,
                        'sync_requested_at'=>null,'next_run_at'=>$stamp,'last_error'=>null,'created_at'=>$stamp,'updated_at'=>$stamp,'completed_at'=>null];
                    if($this->model->db->insert($this->table(),$run)===false){throw new \RuntimeException('Não foi possível agendar o fechamento.');}$run['id']=(int)$this->model->db->insert_id();
                }
                if($run['config_hash']!==$hash){$this->write($run,['status'=>'blocked','last_error'=>'A configuração ou os destinatários mudaram após o agendamento. Confira o histórico e conclua esta competência pelo pacote mensal.'],$stamp);return;}
                if(in_array($run['status'],['blocked','failed'],true)||$run['next_run_at']>$stamp){return;}
                if($c['sync_before']==='1'){
                    $queue=new SyncQueue($this->model);$sync=$queue->state($c['environment']);$requested=$run['sync_requested_at']??$stamp;
                    if(($sync['status']??'')!=='completed'||($sync['updated_at']??'')<$requested){
                        if(empty($run['sync_requested_at'])){
                            $this->write($run,['sync_requested_at'=>$stamp,'status'=>'waiting','last_error'=>'Aguardando a sincronização nacional antes de preparar o pacote.'],$stamp);
                            
                        }
                        if(!$sync||($sync['status']??'')==='completed'){$queue->start($c['environment'],'full');}
                        if(in_array($sync['status']??'',['failed','cancelled'],true)){$this->write($run,['status'=>'blocked','last_error'=>'A sincronização exige revisão. Nenhum novo pacote foi enviado.'],$stamp);}
                        return;
                    }
                }
                $parts=json_decode($run['plan_json'],true,16,JSON_THROW_ON_ERROR);$delivery=($this->deliveryFactory)();$package=new MonthlyPackage($this->model);
                foreach($parts as $index=>&$part){
                    if(in_array($part['status'],['sent','empty'],true)){continue;}
                    $filters=['environment'=>$c['environment'],'month'=>$run['month'],'direction'=>$part['direction'],'format'=>$c['format'],'report_type'=>$settings['closing_report']??'synthetic'];
                    try{
                        if (!empty($part['package_job_id']) || PackageLinks::mode($settings) === 'link' || $package->needsParts($filters)) {
                            $queue = new PackageQueue($this->model, null, $delivery);
                            if (empty($part['package_job_id'])) {
                                $prepared = $queue->start($filters); $part['package_job_id'] = $prepared['id'];
                                $this->write($run, ['plan_json' => json_encode($parts, JSON_THROW_ON_ERROR)], $stamp);
                            }
                            // The saved monthly delegation already authorizes delivery. Queue it now,
                            // so the package worker can mail the link as soon as every file is ready.
                            if (PackageLinks::mode($settings) === 'link') { $queue->send($part['package_job_id'], $c['recipient_ids']); }
                            $prepared = $queue->process($part['package_job_id']);
                            if ($prepared['status'] === 'ready' && $prepared['documents'] > 0) {
                                $fresh = $this->model->settings();
                                if (($fresh['monthly_closing']['enabled'] ?? '0') !== '1' || !hash_equals($hash, MonthlySchedule::identity($fresh['monthly_closing'], $fresh['accounting_recipients'], $fresh['closing_report'] ?? 'synthetic'))) { throw new \RuntimeException('Configuração alterada durante o fechamento.'); }
                                $queue->send($part['package_job_id'], $c['recipient_ids']);
                            } elseif ($prepared['status'] === 'sent' || ($prepared['status'] === 'ready' && $prepared['documents'] === 0)) {
                                $part['status'] = $prepared['status'] === 'sent' ? 'sent' : 'empty';
                            } elseif (in_array($prepared['status'], ['failed', 'blocked'], true)) {
                                $this->write($run, ['status' => $prepared['status'] === 'blocked' ? 'uncertain' : 'failed', 'last_error' => $prepared['error']], $stamp); return;
                            }
                            $this->write($run, ['plan_json' => json_encode($parts, JSON_THROW_ON_ERROR), 'status' => 'pending', 'last_error' => null], $stamp);
                            return;
                        }
                        if($part['status']==='attempting'){
                            $prior=$delivery->resultFor($filters,$part['fingerprint'],$c['recipient_ids']);
                            if($prior&&$prior['status']==='sent'){$part['status']='sent';$part['delivery_id']=(int)$prior['id'];$this->write($run,['plan_json'=>json_encode($parts,JSON_THROW_ON_ERROR)],$stamp);continue;}
                            if($prior){$this->write($run,['status'=>'uncertain','last_error'=>'Tentativa anterior sem confirmação SMTP. Confira o histórico antes de reenviar.'],$stamp);return;}
                        }
                        $report=$package->report($filters);
                        if($report['total']===0){$part['status']='empty';$this->write($run,['plan_json'=>json_encode($parts,JSON_THROW_ON_ERROR)],$stamp);continue;}
                        // Revalidate the saved delegation immediately before any delivery attempt.
                        $fresh=$this->model->settings();if(($fresh['monthly_closing']['enabled']??'0')!=='1'||($fresh['provider']['tax_id']??'')!==$issuer||($fresh['closing_report']??'synthetic')!==$filters['report_type']||!hash_equals($hash,MonthlySchedule::identity($fresh['monthly_closing'],$fresh['accounting_recipients'],$fresh['closing_report']??'synthetic'))){throw new \RuntimeException('Configuração alterada durante o fechamento.');}
                        $active=$this->model->db->where('staffid',$staff)->where('active',1)->get(db_prefix().'staff')->row_array();
                        if(!$active||empty($active['admin'])){throw new \RuntimeException('O responsável pelo fechamento não está autorizado.');}
                        $part['fingerprint']=$report['fingerprint'];$part['status']='attempting';
                        $this->write($run,['plan_json'=>json_encode($parts,JSON_THROW_ON_ERROR),'last_error'=>null],$stamp);
                        $result=$delivery->send($filters,$report['fingerprint'],$c['recipient_ids']);
                        $part['status']='sent';$part['delivery_id']=(int)$result['id'];
                        $this->write($run,['plan_json'=>json_encode($parts,JSON_THROW_ON_ERROR),'status'=>'pending','failures'=>0],$stamp);
                    }catch(\Throwable $error){
                        if ($error instanceof PackageRequiresParts) {
                            $prepared = (new PackageQueue($this->model, null, $delivery))->start($filters); $part['package_job_id'] = $prepared['id']; $part['status'] = 'pending';
                            $this->write($run, ['plan_json' => json_encode($parts, JSON_THROW_ON_ERROR), 'status' => 'pending', 'last_error' => null], $stamp); return;
                        }
                        $prior=null;try{if($part['fingerprint']!==''){$prior=$delivery->resultFor($filters,$part['fingerprint'],$c['recipient_ids']);}}catch(\Throwable $ignored){if($part['status']==='attempting'){$this->write($run,['status'=>'uncertain','last_error'=>'Não foi possível confirmar a tentativa. Confira o histórico antes de reenviar.'],$stamp);return;}}
                        if($prior&&$prior['status']==='sent'){$part['status']='sent';$part['delivery_id']=(int)$prior['id'];$this->write($run,['plan_json'=>json_encode($parts,JSON_THROW_ON_ERROR)],$stamp);return;}
                        if($prior){$this->write($run,['status'=>'uncertain','last_error'=>'O SMTP não confirmou o envio. O módulo não repetirá esta tentativa automaticamente.'],$stamp);return;}
                        $part['status']='pending';$failures=(int)$run['failures']+1;
                        $this->write($run,['plan_json'=>json_encode($parts,JSON_THROW_ON_ERROR),'failures'=>$failures,'status'=>$failures<3?'waiting':'failed',
                            'next_run_at'=>$now->modify('+'.(5*$failures).' minutes')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                            'last_error'=>'Não foi possível preparar o pacote. Verifique os documentos, o relatório e a configuração de e-mail; consulte os logs.'],$stamp);
                        try{OperationalLog::current()->record('error','accounting.automatic','Falha no fechamento mensal automático.',['exception_class'=>get_class($error),'environment'=>$c['environment'],'operation_status'=>'failed']);}catch(\Throwable $ignored){}return;
                    }
                    // One actual SMTP delivery per cron; separate packages resume without resending the first.
                    unset($part);if($index<count($parts)-1){return;}break;
                }
                unset($part);$this->write($run,['status'=>'completed','completed_at'=>$stamp,'last_error'=>null,'plan_json'=>json_encode($parts,JSON_THROW_ON_ERROR)],$stamp);
            });
        });
    }
    private function write(array &$run,array $changes,string $stamp): void
    {
        $changes['updated_at']=$stamp;
        if($this->model->db->where('id',(int)$run['id'])->where('scope',nfse_nacional_scope())->where('issuer_tax_id',$run['issuer_tax_id'])->update($this->table(),$changes)===false){throw new \RuntimeException('Não foi possível salvar o fechamento mensal.');}
        $run=array_replace($run,$changes);
    }
    public function history(): array
    {
        if(!$this->model->db->table_exists($this->table())){return [];}
        // Resolve settings BEFORE opening a CI query-builder chain: settings() also queries this connection.
        $issuer=$this->model->settings()['provider']['tax_id'];$scope=nfse_nacional_scope();
        $query=$this->model->db->select('month,environment,status,last_error,updated_at,completed_at')->where('scope',$scope)->where('issuer_tax_id',$issuer)->order_by('id','desc')->limit(12)->get($this->table());
        if(!$query){$code=method_exists($this->model->db,'error')?(int)($this->model->db->error()['code']??0):0;throw new \RuntimeException('Histórico mensal indisponível.',$code);}
        return $query->result_array();
    }
}
