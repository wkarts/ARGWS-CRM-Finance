<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once __DIR__.'/../autoload.php';
require_once __DIR__.'/../helpers/multiempresa_helper.php';
class Multiempresa extends AdminController
{
    public function __construct() {
        parent::__construct();
        if (defined('PME_CONTEXT_READY')) { redirect(multiempresa_app()->config['native_url'].'admin/multiempresa'); }
        if (!$this->app_modules->is_active('multiempresa') && !in_array($this->router->fetch_method(),['uninstall','uninstall_plan','uninstall_confirm','uninstall_step','uninstall_finish'],true)) { show_404(); }
    }
    public function index() {
        if (!is_admin() && !staff_can('view','multiempresa')) { access_denied('multiempresa'); }
        $app=multiempresa_app();
        $actor=$app->auth->syncNative((int)get_staff_user_id());
        $panel=new \Multiempresa\Http\Panel($app,$actor);
        $notice=''; $secret=null;
        if ($this->input->method()==='post') {
            $action=(string)$this->input->post('action');
            $cap=in_array($action,['organization','company'],true)?'create':'edit';
            if (!is_admin() && !staff_can($cap,'multiempresa')) { access_denied('multiempresa'); }
            try { [$notice,$secret]=$panel->action($action); }
            catch (\Multiempresa\Domain\Failure $e) { $notice=$e->getMessage(); }
            catch (Throwable $e) { $notice='A operação não foi concluída. Confira o estado da empresa, as etapas realizadas e os registros antes de retomar.'; log_message('error','Multiempresa action '.preg_replace('/[^a-z_]/','',$action).': '.get_class($e)); }
        }
        $this->load->view('multiempresa/manage',['title'=>'Empresas','panel'=>$panel,'notice'=>$notice,'secret'=>$secret]);
    }
    public function authorize() {
        try {
            $app=multiempresa_app(); $actor=$app->auth->syncNative((int)get_staff_user_id());
            $company=(string)$this->input->get('company');
            $code=$app->auth->issueTicket($actor,$company,(string)$this->input->get('challenge'));
            $this->output->set_header('Referrer-Policy: no-referrer');
            redirect($app->catalog->url($app->catalog->company($company)).'__pme/callback?code='.rawurlencode($code));
        } catch (\Multiempresa\Domain\Failure $e) { show_error(html_escape($e->getMessage()),$e->status); }
    }

    public function companies() {
        $this->jsonAction(function($app,$actor){
            $manager=new \Multiempresa\Application\CompanyManager($app);
            return $manager->grid($actor,$this->input->get() ?: []);
        });
    }
    public function uninstall() {
        if(!is_admin()){access_denied('multiempresa');}
        $app=multiempresa_app();$actor=$app->auth->syncNative((int)get_staff_user_id());
        $this->load->view('multiempresa/uninstall',['title'=>'Remover Multiempresa','execution'=>(new \Multiempresa\Application\Uninstallation($app))->latest($actor)]);
    }
    public function uninstall_plan() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\Uninstallation($app))->prepare($actor,(string)$this->input->post('mode')),'delete',true);
    }
    public function uninstall_confirm() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\Uninstallation($app))->confirm($actor,(string)$this->input->post('id'),(string)$this->input->post('confirmation'),(bool)$this->input->post('accepted')),'delete',true);
    }
    public function uninstall_step() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\Uninstallation($app))->advance($actor,(string)$this->input->post('id')),'delete',true);
    }
    public function uninstall_finish() {
        if(!is_admin()){access_denied('multiempresa');}if($this->input->method()!=='post'){show_error('Use POST.',405);}
        try{$app=multiempresa_app();$actor=$app->auth->syncNative((int)get_staff_user_id());$service=new \Multiempresa\Application\Uninstallation($app);$id=(string)$this->input->post('id');$service->assertReady($actor,$id);define('PME_UNINSTALL_APPROVED',true);$this->session->unset_userdata('multiempresa_active_company');
            $path=dirname(__DIR__);$version=\Multiempresa\Perfex\Version::current();class_exists(\Multiempresa\Domain\Failure::class);class_exists(\Multiempresa\Application\ExecutionLog::class);class_exists(\Multiempresa\Infrastructure\Schema::class);$removed=$this->app_modules->uninstall('multiempresa');
            if(!$removed||is_dir($path)){if(!$this->db->where('module_name','multiempresa')->get(db_prefix().'modules')->row()){$this->db->insert(db_prefix().'modules',['module_name'=>'multiempresa','installed_version'=>$version,'active'=>0]);}throw new \Multiempresa\Domain\Failure('uninstall_files','Os recursos confirmados foram processados, mas o servidor não concluiu a remoção dos arquivos do módulo. Reinstale o pacote para retomar a finalização.',409);}
            $service->finish($actor,$id);set_alert('success','Multiempresa removido conforme o escopo confirmado. Instalação principal preservada.');redirect($app->config['native_url'].'admin/modules');}
        catch(\Multiempresa\Domain\Failure $error){show_error(html_escape($error->getMessage()),$error->status);}
    }
    public function installation() {
        $this->jsonAction(function($app,$actor){if(empty($actor['platform_admin'])){throw new \Multiempresa\Domain\Failure('platform_admin','Acesso restrito ao administrador global.',403);}return (new \Multiempresa\Application\Installation($app))->get();});
    }
    public function configure_installation() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\Installation($app))->configure($actor,(string)$this->input->post('organization_id')),'edit',true);
    }
    public function switch_company() {
        if($this->input->method()!=='post'){show_error('Use POST.',405);}
        try {
            $app = multiempresa_app();
            $actor = $app->auth->syncNative((int)get_staff_user_id());
            $target = (string)$this->input->post('company_id');
            $switch = new \Multiempresa\Application\CompanySwitch($app);
            $entry = $switch->fromInstallation($actor, $target, $_SERVER['HTTP_HOST'] ?? '');
            $this->session->set_userdata('multiempresa_active_company', $target);
            if ($entry['session'] !== null) {
                \Multiempresa\Http\Response::companySession($target, $entry['url'], $entry['session'], $app->config['require_https'] ?? true);
                header('Referrer-Policy: no-referrer');
                \Multiempresa\Http\Response::redirect($entry['url'].'admin');
            }
            \Multiempresa\Http\Response::redirect($entry['url'].'__pme/start');
        }
        catch(\Multiempresa\Domain\Failure $e){show_error(html_escape($e->getMessage()),$e->status);}
    }
    public function return_to_installation() {
        try{$app=multiempresa_app();$actor=$app->auth->syncNative((int)get_staff_user_id());(new \Multiempresa\Application\Installation($app))->returnToNative($actor,(string)$this->input->get('request'));$this->session->unset_userdata('multiempresa_active_company');$this->output->set_header('Cache-Control: no-store, private');$this->output->set_header('Referrer-Policy: no-referrer');redirect((new \Multiempresa\Application\CompanyRoutes($app))->url(\Multiempresa\Application\Installation::ID).'admin');}
        catch(\Multiempresa\Domain\Failure $e){show_error(html_escape($e->getMessage()),$e->status);}
    }
    public function company() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\CompanyManager($app))->detail($actor,(string)$this->input->get('id')));
    }
    public function staff_choices() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\CompanyManager($app))->staffChoices($actor,(string)$this->input->get('company_id'),(string)$this->input->get('search')),'edit');
    }
    public function staff_companies() {
        $write = $this->input->method() === 'post';
        $this->jsonAction(function ($app,$actor) use ($write) {
            if (!is_admin() || empty($actor['platform_admin'])) {
                throw new \Multiempresa\Domain\Failure('staff_access','Acesso restrito à administração da instalação principal.',403);
            }
            $service = new \Multiempresa\Application\StaffCompanies($app);
            $params = $service::parameters(($write ? $this->input->post() : $this->input->get()) ?: []);
            return $service->request($actor,$service->nativeStaff($params['staff_id']),null,$params,$write);
        }, '', $write);
    }
    public function provision() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\Onboarding($app))->status($actor,(string)$this->input->get('id')));
    }
    public function company_action() {
        $action=(string)$this->input->post('operation');
        $cap=$action==='advance'?'view':(in_array($action,['check','begin','draft','start_draft'],true)?'create':($action==='remove'?'delete':'edit'));
        $this->jsonAction(function($app,$actor)use($action){
            $p=$this->input->post() ?: []; $id=(string)($p['company_id']??'');
            $manager=new \Multiempresa\Application\CompanyManager($app);
            $wizard=new \Multiempresa\Application\Onboarding($app);
            if(in_array($action,['check','begin','draft','start_draft'],true)){
                try {
                    return match ($action) {
                        'check' => $wizard->check($actor, $p),
                        'begin' => $wizard->begin($actor, $p),
                        'draft' => $wizard->begin($actor, array_replace($p, ['save_only'=>true])),
                        'start_draft' => $wizard->startDraft($actor, $p),
                    };
                } catch (\Multiempresa\Domain\Failure $e) {
                    if (in_array($e->reason, ['invalid_identifier','invalid_prefix'], true)) {
                        try {
                            $details = \Multiempresa\Application\ExecutionLog::exception($e);
                            $details['operation'] = $action;
                            (new \Multiempresa\Application\ExecutionLog($app))->record('provision.validation', 'failed', $actor['id'], null, null, null, $details);
                        } catch (Throwable) {
                            log_message('error', 'Multiempresa: falha ao registrar o diagnóstico do assistente.');
                        }
                    }
                    throw $e;
                }
            }
            if($action==='advance'){if(!is_admin()&&!staff_can('create','multiempresa')&&!staff_can('edit','multiempresa')){throw new \Multiempresa\Domain\Failure('permission','Sem permissão para executar o provisionamento.',403);}return $wizard->advance($actor,(string)($p['id']??''));}
            if($action==='save'){$manager->save($actor,$id,$p);return ['message'=>'Configurações salvas.','company'=>$manager->detail($actor,$id),'selector'=>$this->selectorCompanies($app,$actor)];}
            if ($action === 'status') {
                $status = (string)($p['status'] ?? '');
                $manager->changeStatus($actor, $id, $status);
                return ['message'=>$status === 'suspended' ? 'Empresa suspensa.' : 'Empresa reativada.', 'status'=>$status];
            }
            if($action==='remove'){throw new \Multiempresa\Domain\Failure('impact_required','Gere e confirme o plano de exclusão antes de remover a empresa.',409);}
            if($action==='backup'){
                $lock=new \Multiempresa\Infrastructure\AdvisoryLock($app,'updates');
                $company=$manager->managed($actor,$id);$manager->assertEditable($company);
                $job=(new \Multiempresa\Application\ControlJobs($app))->queueBackup($actor,$id);
                return ['message'=>'Backup solicitado. Acompanhe em Atualizações e backups.','job_id'=>$job];
            }
            if($action==='module_available'){
                $company=$manager->managed($actor,$id);$manager->assertEditable($company);
                (new \Multiempresa\Application\Modules($app))->makeAvailable($id,(string)($p['module']??''),!empty($p['reviewed']),true);
                return ['message'=>'Módulo disponível nesta empresa.','company'=>$manager->detail($actor,$id)];
            }
            if($action==='module_withdraw'){
                $company = $manager->managed($actor,$id);
                $manager->assertEditable($company);
                (new \Multiempresa\Application\Modules($app))->withdraw($id,(string)($p['module'] ?? ''));
                return ['message'=>'Disponibilidade do módulo removida.','company'=>$manager->detail($actor,$id)];
            }
            if($action==='module'){
                $company=$manager->managed($actor,$id);$manager->assertEditable($company);
                $modules=new \Multiempresa\Application\Modules($app);$name=(string)($p['module']??'');
                if(!empty($p['enabled'])){$modules->approve($id,$name,!empty($p['reviewed']));}
                else{$modules->disable($id,$name);}
                return ['message'=>'Módulo atualizado nesta empresa.','company'=>$manager->detail($actor,$id)];
            }
            throw new \Multiempresa\Domain\Failure('action','Operação desconhecida.');
        },$cap,true);
    }
    private function selectorCompanies($app, array $actor): array {
        $installation = (new \Multiempresa\Application\Installation($app))->get();
        return (new \Multiempresa\Application\CompanyChoices($app))->recent(
            $actor['id'], $installation['active'] ? $installation['organization_id'] : ''
        );
    }
    public function company_search() {
        $this->jsonAction(function ($app, $actor) {
            $search = $this->input->get('search');
            $page = $this->input->get('page');
            return (new \Multiempresa\Application\CompanyChoices($app))->fromInstallation(
                $actor, is_string($search) ? $search : '', is_scalar($page) ? (int)$page : 1
            );
        }, '');
    }
    public function module_job_start() {
        $this->jsonAction(function ($app, $actor) {
            $jobs = new \Multiempresa\Application\ModuleJobs($app);
            $job = $jobs->enqueue(
                $actor, (string)$this->input->post('company_id'), (string)$this->input->post('module_action'),
                (array)$this->input->post('modules'), (bool)$this->input->post('reviewed')
            );
            $jobs->launch($job['id']);
            return $job;
        }, 'edit', true);
    }
    public function module_job_status() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\ModuleJobs($app))->status($actor,(string)$this->input->get('id')));
    }
    public function restore_start() {
        $kind = (string)$this->input->post('restore_kind');
        $this->jsonAction(function ($app, $actor) use ($kind) {
            $service = new \Multiempresa\Application\RestoreJobs($app);
            $job = $service->enqueue($actor, $kind, $this->input->post() ?: [], $_FILES['external_sql'] ?? null);
            $service->launch($job['id']);
            return $job;
        }, $kind === 'create' ? 'create' : 'edit', true);
    }
    public function restore_status() {
        $this->jsonAction(fn($app, $actor)=>(new \Multiempresa\Application\RestoreJobs($app))->status($actor, (string)$this->input->get('id')));
    }
    public function restore_retry() {
        $this->jsonAction(function ($app, $actor) {
            $service = new \Multiempresa\Application\RestoreJobs($app);
            $job = $service->retry($actor, (string)$this->input->post('id'));
            $service->launch($job['id']);
            return $job;
        }, 'edit', true);
    }
    public function global_settings() {
        $this->jsonAction(function($app,$actor){if(empty($actor['platform_admin'])){throw new \Multiempresa\Domain\Failure('platform_admin','Somente o administrador global pode consultar integrações.',403);}return (new \Multiempresa\Application\GlobalSettings($app))->get(true);});
    }
    public function save_global_settings() {
        $this->jsonAction(function($app,$actor){$input=json_decode((string)$this->input->post('configuration'),true,32,JSON_THROW_ON_ERROR);return (new \Multiempresa\Application\GlobalSettings($app))->save($actor,$input);},'edit',true);
    }
    public function acme_status() {
        $this->jsonAction(function($app,$actor) {
            if (empty($actor['platform_admin'])) {
                throw new \Multiempresa\Domain\Failure('platform_admin', 'Acesso restrito à administração global.',403);
            }
            $cfg = (new \Multiempresa\Application\GlobalSettings($app))->get();
            return (new \Multiempresa\Application\AcmeCertificates($app))->status($cfg['acme']);
        });
    }

    public function acme_publisher() {
        if ($this->input->method() !== 'get' || !is_admin()) {
            show_404();
            return;
        }
        $app = multiempresa_app();
        $actor = $app->auth->syncNative((int)get_staff_user_id());
        if (empty($actor['platform_admin'])) {
            show_404();
            return;
        }
        $script = file_get_contents(dirname(__DIR__).'/resources/cloudpanel-tls-publisher.txt');
        if ($script === false) {
            show_404();
            return;
        }
        $this->output->set_header('Cache-Control: no-store')->set_header('X-Content-Type-Options: nosniff')
            ->set_header('Content-Disposition: attachment; filename="multiempresa-tls-publisher.py"')
            ->set_content_type('text/plain')->set_output($script);
    }

    public function test_cloudflare() {
        $this->jsonAction(function($app,$actor){if(empty($actor['platform_admin'])){throw new \Multiempresa\Domain\Failure('platform_admin','Somente o administrador global pode testar esta conexão.',403);}$input=$this->input->post('dns')??[];if(!is_array($input)){throw new \Multiempresa\Domain\Failure('cloudflare_configuration','Campos de conexão inválidos.');}$cfg=(new \Multiempresa\Application\GlobalSettings($app))->dnsForTest($input);return (new \Multiempresa\Integration\Cloudflare($app))->diagnose($cfg);},'edit',true);
    }
    public function test_global_database() {
        $this->jsonAction(function($app,$actor){if(empty($actor['platform_admin'])){throw new \Multiempresa\Domain\Failure('platform_admin','Somente o administrador global pode testar esta conexão.',403);}return (new \Multiempresa\Application\DatabaseProvisioning($app))->check((new \Multiempresa\Application\GlobalSettings($app))->get()['database']);},'edit',true);
    }
    public function lookup() {
        $this->jsonAction(function($app,$actor){if(!is_admin()&&!staff_can('create','multiempresa')&&!staff_can('edit','multiempresa')){throw new \Multiempresa\Domain\Failure('permission','Sem permissão para consultar dados cadastrais.',403);}$app->limits->hit('lookup:'.$actor['id'],20,60);return (new \Multiempresa\Application\Lookups($app))->lookup($actor,(string)$this->input->get('type'),(string)$this->input->get('value'));});
    }
    public function bulk_choices() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\CompanyBulk($app))->choices(
            $actor,(string)$this->input->get('kind'),(string)$this->input->get('q')
        ),'edit');
    }
    public function bulk_start() {
        $this->jsonAction(function($app,$actor){
            $bulk = new \Multiempresa\Application\CompanyBulk($app);
            $input = $this->input->post() ?: [];
            $status = match ($input['command'] ?? '') {
                'preview' => $bulk->preview($actor,$input),
                'confirm' => $bulk->confirm($actor,(string)($input['id'] ?? ''),false),
                'retry' => $bulk->confirm($actor,(string)($input['id'] ?? ''),true),
                default => throw new \Multiempresa\Domain\Failure('bulk_command','Ação inválida.'),
            };
            $bulk->launch($status['id']);
            return $status;
        },'edit',true);
    }
    public function bulk_status() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\CompanyBulk($app))->status(
            $actor,(string)$this->input->get('id')
        ),'edit');
    }

    public function start_company_import() {
        $this->jsonAction(function ($app, $actor) {
            $app->limits->hit('company-import:'.$actor['id'], 6, 60);
            $imports = new \Multiempresa\Application\CompanyImport($app);
            $job = $imports->enqueue(
                $actor, (string) $this->input->post('organization_id'), (string) $this->input->post('cnpjs'),
                $this->input->post('provision') === '1', $this->input->post('activate_modules') === '1'
            );
            $imports->launch($job['id']);
            return $job;
        }, 'create', true);
    }
    public function company_import_status() {
        $this->jsonAction(function ($app, $actor) {
            $imports = new \Multiempresa\Application\CompanyImport($app);
            $id = (string) $this->input->get('id');
            $job = $id === '' ? $imports->latest($actor, (string) $this->input->get('organization_id')) : $imports->status($actor, $id);
            if ($job && in_array($job['status'], ['done','failed'], true)) {
                $job['selector'] = $this->selectorCompanies($app, $actor);
            }
            return $job;
        });
    }
    public function organizations() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\Organizations($app))->grid($actor,$this->input->get()?:[]));
    }
    public function organization() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\Organizations($app))->detail($actor,(string)$this->input->get('id')));
    }
    public function save_organization() {
        $cap=$this->input->post('id')?'edit':'create';$this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\Organizations($app))->save($actor,$this->input->post()?:[]),$cap,true);
    }
    public function organization_entry() {
        try{$app=multiempresa_app();$actor=$app->auth->syncNative((int)get_staff_user_id());$org=(string)$this->input->get('id');$companies=$app->catalog->accessible($actor['id'],$org);if(!$companies){throw new \Multiempresa\Domain\Failure('membership_required','Você não possui acesso a empresas ativas desta organização.',403);}redirect($app->catalog->url($companies[0]).'__pme/start');}
        catch(\Multiempresa\Domain\Failure $e){show_error(html_escape($e->getMessage()),$e->status);}
    }
    public function impact_plan() {
        $op=(string)$this->input->post('operation');$this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\ImpactPlans($app))->create($actor,$op,(string)$this->input->post('target'),$this->input->post()?:[]),str_starts_with($op,'delete_')?'delete':'edit',true);
    }
    public function confirm_impact() {
        $id=(string)$this->input->post('plan_id');$plan=multiempresa_app()->db->one('SELECT operation FROM pme_plans WHERE id=?',[$id]);
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\ImpactPlans($app))->confirm($actor,$id,(string)$this->input->post('confirmation'),(bool)$this->input->post('accepted')),str_starts_with($plan['operation']??'','delete_')?'delete':'edit',true);
    }
    public function certificate() {
        $company=(string)$this->input->post('company_id');$row=multiempresa_app()->db->one('SELECT schema_version FROM pme_companies WHERE id=?',[$company]);
        $this->jsonAction(function($app,$actor)use($company){$service=new \Multiempresa\Application\Certificates($app);if($this->input->post('remove')){$service->remove($actor,$company);return ['message'=>'Certificado removido.'];}$file=$_FILES['certificate']??null;if(!$file||$file['error']!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name'])||$file['size']>4194304){throw new \Multiempresa\Domain\Failure('certificate_upload','Falha no envio do certificado. Limite: 4 MB.');}return $service->import($actor,$company,$file['name'],file_get_contents($file['tmp_name']),(string)$this->input->post('certificate_password'));},$row&&(int)$row['schema_version']===0?'create':'edit',true);
    }
    public function logs() {
        $this->jsonAction(fn($app,$actor)=>(new \Multiempresa\Application\ExecutionLog($app))->query($actor,$this->input->get()?:[]));
    }
    public function download_logs() {
        if(!is_admin()&&!staff_can('view','multiempresa')){access_denied('multiempresa');} $app=multiempresa_app();$actor=$app->auth->syncNative((int)get_staff_user_id());$service=new \Multiempresa\Application\ExecutionLog($app);$filters=$this->input->get()?:[];$filters['page']=1;$data=[];
        $this->output->set_header('Cache-Control: no-store')->set_header('Content-Disposition: attachment; filename="multiempresa-logs-'.gmdate('Ymd-His').'.jsonl"')->set_content_type('application/x-ndjson');
        $stream=tmpfile();if(!$stream){show_error('Não foi possível preparar o arquivo de logs.',503);return;}
        try{
            $app->db->transaction(function()use($service,$actor,&$filters,&$data,$stream){
                $data=$service->query($actor,$filters,true);
                do{foreach($data['rows'] as $r){$line=json_encode($r,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)."\n";if(fwrite($stream,$line)!==strlen($line)){throw new RuntimeException('Log export write failed');}}if($filters['page']>=$data['pages']){break;}$filters['page']++;$data=$service->query($actor,$filters,true);}while(true);
            });
            $app->audit->log('logs.downloaded',$actor['id'],null,['filters'=>array_intersect_key($filters,array_flip(['organization_id','company_id','execution_id','from','to','status']))]);
            rewind($stream);header('Cache-Control: no-store');header('Content-Type: application/x-ndjson; charset=utf-8');header('Content-Disposition: attachment; filename="multiempresa-logs-'.gmdate('Ymd-His').'.jsonl"');fpassthru($stream);
        }finally{fclose($stream);}exit;

    }
    private function jsonAction(callable $callback,string $cap='view',bool $post=false): void {
        $status=200;
        try {
            if(($post && $this->input->method()!=='post') || (!$post && $this->input->method()!=='get')){throw new \Multiempresa\Domain\Failure('method','Método não permitido.',405);}
            if($cap!=='' && !is_admin() && (!staff_can('view','multiempresa') || !staff_can($cap,'multiempresa'))){throw new \Multiempresa\Domain\Failure('permission','Você não tem permissão para esta operação.',403);}
            $app=multiempresa_app();$actor=$app->auth->syncNative((int)get_staff_user_id());
            // Long jobs must not hold the native PHP session lock and block parallel navigation.
            if(session_status()===PHP_SESSION_ACTIVE){session_write_close();}
            $data=['ok'=>true,'data'=>$callback($app,$actor)];
        } catch(\Multiempresa\Domain\Failure $e){$status=$e->status;$data=['ok'=>false,'error'=>$e->reason,'message'=>$e->getMessage()];}
        catch(Throwable $e){if(isset($app,$actor)){try{(new \Multiempresa\Application\ExecutionLog($app))->record('administration.failed','failed',$actor['id'],null,null,null,\Multiempresa\Application\ExecutionLog::exception($e));}catch(Throwable){}}$status=503;$data=['ok'=>false,'error'=>'operation_failed','message'=>'Não foi possível concluir. Consulte o andamento antes de tentar novamente.'];log_message('error','Multiempresa companies: '.get_class($e));}
        if ($this->input->method() === 'post' && $this->input->post('operation') === 'check') {
            $validator = \Multiempresa\Application\Onboarding::class.'::DATABASE_VALIDATOR';
            $data['database_validator'] = defined($validator) ? constant($validator) : null;
        }
        $data['csrf']=['name'=>$this->security->get_csrf_token_name(),'hash'=>$this->security->get_csrf_hash()];
        $this->output->set_status_header($status)->set_header('Cache-Control: no-store')->set_content_type('application/json')->set_output(json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
