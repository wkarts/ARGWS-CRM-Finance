<?php
declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\{Failure, Id};
use Multiempresa\Infrastructure\{AdvisoryLock, Process};

final class CompanyBulk
{
    private const TYPE = 'company_bulk';
    private CompanyBulkOperations $operations;

    public function __construct(private App $app)
    {
        $this->operations = new CompanyBulkOperations($app);
    }

    public function choices(array $actor, string $kind, string $search): array
    {
        $this->authorize($actor);
        return $this->operations->choices($kind, $search);
    }

    public function preview(array $actor, array $input): array
    {
        $this->authorize($actor);
        $operation = $input['operation'] ?? '';
        if (!in_array($operation, ['promote','demote','role','currency'], true)) {
            throw new Failure('bulk_operation', 'Selecione uma operação.');
        }

        $companies = array_column($this->operations->targets(), null, 'id');
        $selected = array_filter(explode(',', (string)($input['company_ids'] ?? '')));
        if (($input['all_companies'] ?? '') === '1') {
            $selected = array_merge($selected, array_diff(array_keys($companies), [Installation::ID]));
        }
        $selected = array_values(array_unique($selected));
        if (!$selected || array_diff($selected, array_keys($companies))) {
            throw new Failure('bulk_companies', 'Selecione pelo menos uma empresa disponível.');
        }

        $staffIds = $operation === 'currency' ? [] : array_values(array_unique(array_filter(explode(',', (string)($input['staff_ids'] ?? '')))));
        if (count($staffIds) > 100 || array_filter($staffIds, static fn($id) => !preg_match('/\A[1-9][0-9]{0,9}\z/', $id))) {
            throw new Failure('bulk_staff', 'Selecione até 100 colaboradores por lote.');
        }
        if (!$staffIds && in_array($operation, ['promote','demote'], true)) {
            throw new Failure('bulk_staff', 'Selecione pelo menos um colaborador.');
        }
        $staff = $this->operations->staff($staffIds);
        if (count($staffIds) !== count($staff) || array_filter($staff, static fn($row) => !(int)$row['active'])) {
            throw new Failure('bulk_staff', 'Revise a seleção. Há colaboradores indisponíveis.');
        }
        $role = $operation === 'role' ? $this->operations->role((int)($input['role_id'] ?? 0)) : null;

        $id = Id::new();
        $work = [];
        foreach ($selected as $target) {
            $work[$target] = $companies[$target] + ['status'=>'waiting','detail'=>'Aguardando análise.'];
        }
        $state = [
            'phase'=>'preview',
            'operation'=>$operation,
            'staff'=>array_map(static fn($row) => [
                'identity'=>hash('sha256', Id::email($row['email'])),
                'name'=>trim($row['firstname'].' '.$row['lastname']) ?: $row['email'],
            ], $staff),
            'role'=>$role ? ['id'=>(int)$role['roleid'],'name'=>$role['name'],'checksum'=>$this->roleHash($role)] : null,
            'targets'=>$work,
        ];

        $this->app->db->exec("INSERT INTO pme_jobs(id,type,target,actor_id,status,created_at,result) VALUES(?,?,?,?,'pending',?,?)", [
            $id,self::TYPE,Installation::ID,$actor['id'],time(),$this->encode($state),
        ]);
        return $this->status($actor, $id);
    }

    public function confirm(array $actor, string $id, bool $retry): array
    {
        $this->authorize($actor);
        $lock = new AdvisoryLock($this->app, self::TYPE.':'.$id);
        $job = $this->job($id, $actor['id']);
        $state = $this->state($job);
        if ($retry) {
            if ($job['status'] !== 'failed' || $state['phase'] !== 'apply' || !in_array('failed', array_column($state['targets'], 'status'), true)) {
                throw new Failure('bulk_retry', 'Nenhuma empresa está disponível para retomar.');
            }
            foreach ($state['targets'] as &$target) {
                if ($target['status'] === 'failed') {
                    $target['status'] = 'ready';
                    $target['detail'] = $target['preview'];
                }
            }
            unset($target);
        } else {
            if ($job['status'] !== 'draft' || (int)$job['finished_at'] < time()-86400
                || !in_array('ready', array_column($state['targets'], 'status'), true)) {
                throw new Failure('bulk_confirm', 'Gere e confira uma prévia válida antes de aplicar o lote.');
            }
            $state['phase'] = 'apply';
            $this->app->audit->log('company_bulk.confirmed', $actor['id'], null, [
                'execution_id'=>$id, 'operation'=>$state['operation'], 'companies'=>count($state['targets']), 'staff'=>array_keys($state['staff']),
            ]);
        }
        unset($state['error']);
        $this->app->db->exec("UPDATE pme_jobs SET status='pending',result=?,started_at=NULL,finished_at=NULL,error_code=NULL WHERE id=?", [$this->encode($state),$id]);
        return $this->status($actor, $id);
    }

    public function status(array $actor, string $id): ?array
    {
        $this->authorize($actor);
        if ($id === '') {
            $id = $this->app->db->one('SELECT id FROM pme_jobs WHERE type=? AND actor_id=? ORDER BY created_at DESC,id DESC LIMIT 1',
                [self::TYPE,$actor['id']])['id'] ?? '';
            if ($id === '') {
                return null;
            }
        }
        $job = $this->job($id, $actor['id']);
        $state = $this->state($job);
        $targets = array_values($state['targets']);
        foreach ($targets as &$target) {
            $target['eligible_names'] = array_values(array_column(array_intersect_key(
                $state['staff'], array_flip($target['eligible'] ?? [])
            ), 'name'));
            unset($target['eligible'], $target['checksum'], $target['preview']);
        }
        unset($target);
        return [
            'id'=>$id, 'status'=>$job['status'], 'phase'=>$state['phase'], 'operation'=>$state['operation'],
            'targets'=>$targets, 'error'=>$state['error'] ?? null,
            'staff'=>array_values(array_column($state['staff'], 'name')), 'role'=>$state['role']['name'] ?? null,
        ];
    }

    public function launch(string $id): void
    {
        Process::background($this->app->config['php_binary'] ?? '', dirname(__DIR__,2).'/scripts/company-bulk-worker.php', $id);
    }

    public function next(): ?string
    {
        return $this->app->db->one("SELECT id FROM pme_jobs WHERE type=? AND status IN ('pending','running') ORDER BY created_at,id LIMIT 1",
            [self::TYPE])['id'] ?? null;
    }

    public function run(string $id): bool
    {
        try {
            $lock = new AdvisoryLock($this->app, self::TYPE.':'.$id);
        } catch (Failure $error) {
            if ($error->reason === 'operation_busy') {
                return false;
            }
            throw $error;
        }
        $job = $this->job($id);
        if (!in_array($job['status'], ['pending','running'], true)) {
            return false;
        }
        $state = $this->state($job);
        $preview = $state['phase'] === 'preview';
        $this->app->db->exec("UPDATE pme_jobs SET status='running',started_at=COALESCE(started_at,?) WHERE id=?", [time(),$id]);

        try {
            $staff = $this->operations->staff(array_keys($state['staff']));
            foreach ($state['staff'] as $staffId => $person) {
                if (empty($staff[$staffId]['active']) || !hash_equals($person['identity'], hash('sha256', Id::email($staff[$staffId]['email'])))) {
                    throw new Failure('bulk_staff_changed', 'O cadastro de um colaborador mudou. Gere uma nova prévia.');
                }
            }
            $role = $state['role'] ? $this->operations->role($state['role']['id']) : null;
            if ($role && !hash_equals($state['role']['checksum'], $this->roleHash($role))) {
                throw new Failure('role_changed', 'A função da empresa principal mudou. Gere uma nova prévia.');
            }

            foreach ($state['targets'] as $company => &$target) {
                if ($target['status'] !== ($preview ? 'waiting' : 'ready')) {
                    continue;
                }
                $actor = $this->app->auth->refresh($job['actor_id']);
                $this->authorize($actor);
                try {
                    $selected = $preview ? $staff : array_intersect_key($staff, array_flip($target['eligible'] ?? []));
                    $result = $this->operations->process($actor, $company, $state['operation'], $selected, $role, $preview ? null : $target);
                    unset($result['grants']);
                    if ($preview) {
                        $result['preview'] = $result['detail'];
                    }
                    $target = array_replace($target, $result);
                    if (!$preview) {
                        $this->app->audit->log('company_bulk.applied', $actor['id'], $company === Installation::ID ? null : $company, [
                            'execution_id'=>$id, 'operation'=>$state['operation'], 'staff'=>array_keys($selected), 'role'=>$role['name'] ?? null,
                        ]);
                    }
                } catch (\Throwable $error) {
                    $target['status'] = $preview ? 'review' : 'failed';
                    $target['detail'] = $error instanceof Failure ? $error->getMessage() : 'Não foi possível concluir nesta empresa. Confira os registros.';
                    if (!($error instanceof Failure)) {
                        (new ExecutionLog($this->app))->record('company_bulk.failed', 'failed', $actor['id'],
                            $company === Installation::ID ? null : $company, null, $id, ExecutionLog::exception($error));
                    }
                }
                $this->app->db->exec('UPDATE pme_jobs SET result=? WHERE id=?', [$this->encode($state),$id]);
            }
            unset($target);
            $status = $preview ? 'draft' : (in_array('failed', array_column($state['targets'], 'status'), true) ? 'failed' : 'done');
        } catch (Failure $error) {
            $state['error'] = $error->getMessage();
            $status = 'failed';
        }
        $this->app->db->exec('UPDATE pme_jobs SET status=?,finished_at=?,result=? WHERE id=?', [$status,time(),$this->encode($state),$id]);
        return true;
    }

    private function authorize(array $actor): void
    {
        if (empty($actor['platform_admin'])) {
            throw new Failure('platform_admin', 'Acesso restrito ao administrador global.', 403);
        }
    }

    private function job(string $id, ?string $actor = null): array
    {
        $job = preg_match('/\A[a-f0-9]{32}\z/', $id)
            ? $this->app->db->one('SELECT * FROM pme_jobs WHERE id=? AND type=?', [$id,self::TYPE]) : null;
        if (!$job || ($actor !== null && $job['actor_id'] !== $actor)) {
            throw new Failure('bulk_missing', 'Lote não encontrado.', 404);
        }
        return $job;
    }

    private function state(array $job): array
    {
        return json_decode($job['result'], true, 64, JSON_THROW_ON_ERROR);
    }

    private function roleHash(array $role): string
    {
        return hash('sha256', $this->encode($role));
    }

    private function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
