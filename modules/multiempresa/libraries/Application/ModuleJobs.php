<?php

declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\{Context, Failure, Id};
use Multiempresa\Http\Resolver;
use Multiempresa\Infrastructure\{AdvisoryLock, Process};

final class ModuleJobs
{
    public function __construct(private App $app) {}

    public function enqueue(array $actor, string $company, string $action, array $modules, bool $reviewed, ?Context $context = null): array
    {
        if (!in_array($action, ['activate','deactivate','available','withdraw'], true) || !$modules) {
            throw new Failure('module_action', 'Selecione pelo menos um módulo e uma operação válida.');
        }
        $names = Modules::selection($modules);
        if ($context) {
            if ($context->companyId !== $company || count($names) !== 1 || !in_array($action, ['activate','deactivate'], true)) {
                throw new Failure('module_access', 'Ação indisponível para esta empresa.', 403);
            }
            (new TenantModules($this->app))->authorize($context, $actor);
            if (!$this->app->db->one('SELECT name FROM pme_modules WHERE company_id=? AND name=?', [$company,$names[0]])) {
                throw new Failure('module_unavailable', 'Este módulo não está disponível para esta empresa.', 403);
            }
        } else {
            $manager = new CompanyManager($this->app);
            $managed = $manager->managed($actor, $company);
            if (in_array($action, ['activate','available'], true) && !$reviewed) {
                throw new Failure('module_review', 'Confirme a compatibilidade dos módulos antes de continuar.');
            }
            if ($action === 'available') {
                $allowed = array_column(array_filter($manager->modules(), static fn($item)=>$item['compatible']),'name');
                if (array_diff($names,$allowed)) {
                    throw new Failure('module_missing', 'Há módulos indisponíveis ou incompatíveis na seleção.');
                }
            }
        }
        $queue = new AdvisoryLock($this->app, 'company-queue:'.$company);
        if ($this->activeFor($company)) {
            throw new Failure('module_busy', 'Já existe uma alteração de módulos nesta empresa. Aguarde a conclusão.', 409);
        }
        if ((new RestoreJobs($this->app))->activeFor($company)) {
            throw new Failure('restore_busy', 'Aguarde a conclusão da restauração antes de alterar os módulos.', 409);
        }
        if (!$context) {
            $manager->assertEditable($managed);
        }
        $id=Id::new();
        $state=['action'=>$action,'modules'=>$names,'completed'=>0,'detail'=>'Aguardando a execução em segundo plano.','tenant'=>(bool)$context];
        $this->app->db->exec("INSERT INTO pme_jobs(id,type,target,actor_id,status,created_at,result) VALUES(?,'module_change',?,?,'pending',?,?)",
            [$id,$company,$context ? $actor['user_id'] : $actor['id'],time(),json_encode($state, JSON_THROW_ON_ERROR)]);
        return ['id'=>$id];
    }

    public function activeFor(string $company): bool
    {
        return (bool)$this->app->db->one("SELECT id FROM pme_jobs WHERE type='module_change' AND target=? AND status IN ('pending','running') LIMIT 1", [$company]);
    }

    public function launch(string $id): void
    {
        Process::background($this->app->config['php_binary'] ?? '', dirname(__DIR__,2).'/scripts/module-job-worker.php', $id);
    }

    public function status(array $actor, string $id, ?Context $context = null): array
    {
        $job = $this->job($id);
        $state = json_decode($job['result'], true, 64, JSON_THROW_ON_ERROR);
        if ($context) {
            if (!$state['tenant'] || $job['target'] !== $context->companyId || $job['target'] !== ($actor['company_id'] ?? null)
                || $job['actor_id'] !== ($actor['user_id'] ?? null)) {
                throw new Failure('module_job_missing', 'Rotina não encontrada.', 404);
            }
            // The job belongs to the administrator who started it. Polling avoids the database being updated.
            $this->app->catalog->membership($job['actor_id'], $job['target']);
        } else {
            (new CompanyManager($this->app))->managed($actor, $job['target']);
        }
        $detail = $state['detail'];
        if ($context) {
            $detail = in_array($job['status'], ['failed','interrupted','cancelled'], true)
                ? 'Não foi possível concluir a alteração. Entre em contato com o suporte se o problema persistir.'
                : explode(' · ', $detail, 2)[0];
        }
        return [
            'status'=>$job['status'],'completed'=>$state['completed'],'total'=>count($state['modules']),
            'detail'=>$detail,
        ];
    }

    public function runQueued(): void
    {
        foreach ($this->app->db->all("SELECT id FROM pme_jobs WHERE type='module_change' AND status IN ('pending','running') ORDER BY created_at LIMIT 10") as $row) {
            if ($this->run($row['id'])) { return; }
        }
    }

    public function run(string $id): bool
    {
        try { $lock = new AdvisoryLock($this->app, 'module-job:'.$id); }
        catch (Failure $e) { if ($e->reason === 'operation_busy') { return false; } throw $e; }
        $job = $this->job($id);
        if (!in_array($job['status'], ['pending','running'], true)) { return false; }
        $state = json_decode($job['result'], true, 64, JSON_THROW_ON_ERROR);
        $company = $job['target'];
        $result = 'failed';
        $error = null;
        try {
            if ($job['status'] === 'running') {
                $result = 'interrupted';
                throw new Failure('module_interrupted', 'A alteração foi interrompida. Revise a situação dos módulos antes de tentar novamente.');
            }
            $this->app->db->exec("UPDATE pme_jobs SET status='running',started_at=? WHERE id=?", [time(),$id]);
            if ($state['tenant']) {
                $membership = $this->app->catalog->membership($job['actor_id'], $company);
                $user = $this->app->db->one('SELECT email FROM pme_users WHERE id=? AND active=1', [$job['actor_id']]);
                $principal = ['user_id'=>$job['actor_id'],'company_id'=>$company,'staff_id'=>$membership['staff_id'],'email'=>$user['email'] ?? ''];
                $context = (new Resolver($this->app))->forCompany($company);
            } else {
                $actor = $this->app->auth->refresh($job['actor_id']);
                $manager = new CompanyManager($this->app);
                $manager->assertEditable($manager->managed($actor, $company));
            }
            $service = new Modules($this->app);
            foreach ($state['modules'] as $name) {
                $progress = function (string $text) use ($id, &$state, $name): void {
                    $state['detail'] = $text.' · '.$name;
                    $this->app->db->exec('UPDATE pme_jobs SET result=? WHERE id=?', [json_encode($state, JSON_THROW_ON_ERROR),$id]);
                };
                $progress('Processando módulo');
                if ($state['tenant']) {
                    (new TenantModules($this->app))->change($context,$principal,$name,$state['action']==='activate',$progress);
                } else {
                    match ($state['action']) {
                        'activate' => $service->approve($company,$name,true,null,$progress),
                        'deactivate' => $service->disable($company,$name),
                        'available' => $service->makeAvailable($company,$name,true,true),
                        'withdraw' => $service->withdraw($company,$name),
                    };
                }
                ++$state['completed'];
            }
            $state['detail']='Alterações concluídas.';
            $result='done';
        } catch (\Throwable $e) {
            $error = $e instanceof Failure ? $e->reason : 'module_job_failed';
            $state['detail'] = ($name ?? '') !== '' ? 'Módulo '.$name.': ' : '';
            $state['detail'] .= $e instanceof Failure ? $e->getMessage() : 'Não foi possível alterar os módulos. Consulte os logs.';
            (new ExecutionLog($this->app))->record('module.toggle', 'failed', $job['actor_id'],$company,null,$id,ExecutionLog::exception($e));
        } finally {
            $this->app->db->exec('UPDATE pme_jobs SET status=?,finished_at=?,error_code=?,result=? WHERE id=?',
                [$result,time(),$error,json_encode($state, JSON_THROW_ON_ERROR),$id]);
        }
        return true;
    }

    private function job(string $id): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) { throw new Failure('module_job_missing', 'Rotina não encontrada.', 404); }
        return $this->app->db->one("SELECT * FROM pme_jobs WHERE id=? AND type='module_change'", [$id])
            ?? throw new Failure('module_job_missing', 'Rotina não encontrada.', 404);
    }
}
