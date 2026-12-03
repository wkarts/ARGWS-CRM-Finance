<?php

declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\{Failure, Id};
use Multiempresa\Infrastructure\{AdvisoryLock, ExternalSql, Files, Process};
use Multiempresa\Perfex\Adapter;

/** Durable company restore requests. Only the worker performs database and filesystem writes. */
final class RestoreJobs
{
    private const LABELS = [
        'validate'=>'Validar o arquivo e o destino',
        'prepare'=>'Preparar a nova empresa',
        'backup'=>'Criar backup de segurança',
        'import'=>'Importar banco de dados e arquivos',
        'switch'=>'Vincular os dados restaurados',
        'schema'=>'Atualizar o esquema e os módulos',
        'verify'=>'Verificar o ambiente restaurado',
    ];

    public function __construct(private App $app) {}

    public function enqueue(array $actor, string $kind, array $input, ?array $upload = null): array
    {
        if (!in_array($kind, ['external','internal','create'], true)) {
            throw new Failure('restore_kind', 'Tipo de restauração inválido.');
        }
        $company = null;
        if ($kind !== 'internal') {
            $this->assertAdmin($actor);
            if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                || !is_uploaded_file($upload['tmp_name'] ?? '')) {
                throw new Failure('external_upload', 'Envie um arquivo SQL ou ZIP. Confira o limite de upload do servidor.');
            }
            $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
            $size = filesize($upload['tmp_name']);
            if (!in_array($extension, ['sql','zip'], true) || !$size || $size > ExternalSql::MAX_UPLOAD) {
                throw new Failure('external_size', 'Envie um backup .sql ou .zip de até 64 MiB.');
            }
            $key = (string)($input['source_encryption_key'] ?? '');
            if ($key !== '' && strlen($key) !== 32) {
                throw new Failure('encryption_key', 'Informe a APP_ENC_KEY original com 32 caracteres.');
            }
        }
        $id = Id::new();
        $plan = ['kind'=>$kind];
        if ($kind === 'create') {
            if (empty($input['confirmed']) || !empty($input['adopt']) || !empty($input['certificate_required'])) {
                throw new Failure('restore_creation', 'Confirme a criação a partir de backup. Cadastre o certificado após a restauração.');
            }
            $creation = array_intersect_key($input, array_flip([
                'name','slug','organization_id','language','timezone','host','port','database','username','db_password',
                'ssl_ca','admin_mode','admin_name','admin_email','admin_password','grant_creator','profile',
                'modules','modules_reviewed',
            ]));
            $creation += ['modules'=>[]];
            $creation += ['request_key'=>$id,'selection_present'=>'1','activate_modules'=>[]];
            $normalized = (new Onboarding($this->app))->normalize($actor, $creation);
            if ($normalized['mode'] !== 'database') {
                throw new Failure('restore_exclusive', 'A criação por backup exige armazenamento em banco exclusivo nas configurações globais.');
            }
            $plan += ['creation'=>$creation,'settings'=>$normalized['settings'],'administrator'=>$normalized['administrator']];
            $organization = $normalized['organization_id'];
            $name = $normalized['name'];
            $backup = true;
        } else {
            $manager = new CompanyManager($this->app);
            $company = $manager->managed($actor, (string)($input['company_id'] ?? ''));
            $organization = $company['organization_id'];
            $name = $company['name'];
            $queue = new AdvisoryLock($this->app, 'company-queue:'.$company['id']);
            if ($this->activeFor($company['id'])) {
                throw new Failure('restore_busy', 'Já existe uma restauração nesta empresa. Consulte o andamento no histórico.', 409);
            }
            if ((new ModuleJobs($this->app))->activeFor($company['id'])) {
                throw new Failure('module_busy', 'Aguarde a conclusão da alteração de módulos antes de restaurar a empresa.', 409);
            }
            $destination = $input['restore_destination'] ?? 'new';
            if (!in_array($destination, ['current','new'], true) || ($destination === 'current' && $company['mode'] !== 'database')) {
                throw new Failure('restore_destination', 'Selecione um destino compatível para a restauração.');
            }
            $updateId = trim((string)($input['update_id'] ?? ''));
            if ($kind === 'internal' && $updateId !== '') {
                $this->assertAdmin($actor);
                if (!preg_match('/\A[a-f0-9]{32}\z/', $updateId)) { throw new Failure('restore_update', 'Plano de atualização inválido.'); }
                if ($destination === 'current') {
                    throw new Failure('restore_destination', 'O backup de um plano de atualização requer um destino vazio.');
                }
            } elseif ($company['status'] !== 'suspended' || !(int)$company['organization_active']) {
                throw new Failure('restore_state', 'Suspenda a empresa em uma organização ativa antes de restaurar.');
            }
            $confirmation = trim((string)($input['confirmation'] ?? ''));
            if (($kind === 'external' || $destination === 'current') && !hash_equals($name, $confirmation)) {
                throw new Failure('restore_confirmation', 'Digite o nome da empresa de destino para confirmar.');
            }
            $connection = $destination === 'new' ? [
                'host'=>trim((string)($input['host'] ?? '')), 'port'=>(int)($input['port'] ?? 3306),
                'database'=>trim((string)($input['database'] ?? '')), 'username'=>trim((string)($input['username'] ?? '')),
                'password'=>(string)($input['db_password'] ?? ''),
            ] : null;
            if ($connection) {
                Id::database($connection['database']);
            }
            $plan += [
                'confirmation'=>$confirmation, 'connection'=>$connection, 'update_id'=>$kind === 'internal' ? $updateId : '',
                'backup_id'=>(string)($input['job_id'] ?? ''), 'prefix'=>trim((string)($input['prefix'] ?? '')),
            ];
            $backup = $destination === 'current';
            if ($kind === 'internal') {
                $this->backupPath($company['id'], $plan);
            }
        }
        if ($upload && $kind !== 'internal') {
            $plan += ['extension'=>$extension,'source_key'=>$key];
            $path = $this->uploadPath($id, $extension);
            Files::mkdir(dirname($path));
            if (!move_uploaded_file($upload['tmp_name'], $path)) {
                throw new Failure('restore_upload_storage', 'Não foi possível guardar o arquivo para processamento.');
            }
            chmod($path, 0600);
        }
        $plan['organization'] = $organization;
        $steps = array_diff_key(self::LABELS, array_flip(array_merge($kind === 'create' ? [] : ['prepare'], $backup ? [] : ['backup'])));
        $state = ['name'=>$name,'phase'=>'validate','steps'=>$steps,'detail'=>'Aguardando o processamento em segundo plano.'];
        try {
            $this->app->db->transaction(function () use ($id,$actor,$company,$plan,$state) {
                $this->app->db->exec("INSERT INTO pme_jobs(id,type,target,actor_id,status,created_at,result) VALUES(?,'restore',?,?,'pending',?,?)",
                    [$id,$company['id'] ?? $id,$actor['id'],time(),json_encode($state, JSON_THROW_ON_ERROR)]);
                $this->app->db->exec('INSERT INTO pme_settings(name,value) VALUES(?,?)', ['restore:'.$id,$this->app->vault->seal($plan)]);
            });
        } catch (\Throwable $e) {
            if (isset($path)) { unlink($path); }
            throw $e;
        }
        return $this->status($actor, $id);
    }

    public function activeFor(string $company): bool
    {
        return (bool)$this->app->db->one("SELECT id FROM pme_jobs WHERE type='restore' AND target=? AND status IN ('pending','running') LIMIT 1", [$company]);
    }

    public function status(array $actor, string $id): array
    {
        $job = $this->job($id);
        if (empty($actor['platform_admin'])) {
            if ($job['actor_id'] !== $actor['id']) {
                throw new Failure('restore_access', 'Restauração não encontrada.', 404);
            }
            (new CompanyManager($this->app))->managed($actor, $job['target']);
        }
        $state = json_decode($job['result'], true, 64, JSON_THROW_ON_ERROR);
        $phase = array_search($state['phase'], array_keys($state['steps']), true);
        $done = $job['status'] === 'done';
        $total = count($state['steps']);
        $completed = $done ? $total : (int)$phase;
        $finished = in_array($job['status'], ['done','failed','interrupted','cancelled'], true);
        $steps = [];
        foreach ($state['steps'] as $key=>$label) {
            $index = count($steps);
            $status = $index < $completed ? 'done' : ($index > $completed || $job['status'] === 'pending' ? 'pending' : ($finished ? 'failed' : 'running'));
            $steps[] = ['label'=>$label,'status'=>$status,'key'=>$key];
        }
        return [
            'id'=>$id,'name'=>$state['name'],'status'=>$job['status'],'steps'=>$steps,'detail'=>$state['detail'],
            'percent'=>(int)floor(100*$completed/$total),'completed'=>$completed,'total'=>$total,
            'company_id'=>$job['target'] === $id ? null : $job['target'],
            'can_retry'=>in_array($job['status'], ['failed','interrupted'], true) && !empty($state['imported']),
        ];
    }

    public function retry(array $actor, string $id): array
    {
        $this->status($actor, $id);
        $lock = new AdvisoryLock($this->app, 'restore-job:'.$id);
        $job = $this->job($id);
        if ($actor['id'] !== $job['actor_id']) {
            throw new Failure('restore_access', 'Solicite a retomada ao administrador que iniciou esta restauração.', 403);
        }
        if (in_array($job['status'], ['failed','interrupted'], true)) {
            $state = json_decode($job['result'], true, 64, JSON_THROW_ON_ERROR);
            if (empty($state['imported'])) {
                throw new Failure('restore_retry', 'A importação precisa ser revisada antes de iniciar uma nova restauração.');
            }
            $queue = new AdvisoryLock($this->app, 'company-queue:'.$job['target']);
            if ($this->activeFor($job['target']) || (new ModuleJobs($this->app))->activeFor($job['target'])) {
                throw new Failure('restore_busy', 'Aguarde a conclusão da rotina em andamento nesta empresa.', 409);
            }
            $this->app->db->exec("UPDATE pme_jobs SET status='pending',error_code=NULL,finished_at=NULL WHERE id=?", [$id]);
        }
        return $this->status($actor, $id);
    }

    public function launch(string $id): void
    {
        Process::background($this->app->config['php_binary'] ?? '', dirname(__DIR__,2).'/scripts/restore-worker.php', $id);
    }

    public function runQueued(): void
    {
        foreach ($this->app->db->all("SELECT id FROM pme_jobs WHERE type='restore' AND status IN ('pending','running') ORDER BY created_at LIMIT 10") as $job) {
            if ($this->run($job['id'])) { return; }
        }
    }

    public function run(string $id): bool
    {
        try {
            $lock = new AdvisoryLock($this->app, 'restore-job:'.$id);
        } catch (Failure $e) {
            if ($e->reason === 'operation_busy') { return false; }
            throw $e;
        }
        $job = $this->job($id);
        if (!in_array($job['status'], ['pending','running'], true)) { return false; }
        $state = json_decode($job['result'], true, 64, JSON_THROW_ON_ERROR);
        $sealed = $this->app->db->one('SELECT value FROM pme_settings WHERE name=?', ['restore:'.$id]);
        $plan = $sealed ? $this->app->vault->open($sealed['value']) : [];
        $path = isset($plan['extension']) ? $this->uploadPath($id, $plan['extension']) : null;
        $company = $job['target'];
        $result = 'failed';
        $error = null;
        try {
            if ($job['status'] === 'running' && empty($state['imported'])) {
                $result = 'interrupted';
                throw new Failure('restore_interrupted', 'O processo foi interrompido antes de confirmar a importação. Confira o destino e o histórico antes de iniciar outra restauração.');
            }
            $this->app->db->exec("UPDATE pme_jobs SET status='running',started_at=COALESCE(started_at,?) WHERE id=?", [time(),$id]);
            $actor = $this->app->auth->refresh($job['actor_id']);
            $this->app->catalog->assertManager($actor, $plan['organization']);
            if ($plan['kind'] !== 'internal') { $this->assertAdmin($actor); }
            $progress = function (string $phase, string $detail = '') use ($id, &$state): void {
                $state['phase'] = $phase;
                $state['detail'] = $detail;
                $this->app->db->exec('UPDATE pme_jobs SET result=? WHERE id=?', [json_encode($state, JSON_THROW_ON_ERROR),$id]);
            };
            if (empty($state['imported'])) {
                $progress('validate');
                if ($plan['kind'] === 'create') {
                    $source = new ExternalSql($path, $plan['extension']);
                    $source->inspect();
                    $progress('prepare');
                    $wizard = new Onboarding($this->app);
                    $workflow = $wizard->begin($actor, $plan['creation'], true);
                    $company = $workflow['company_id'];
                    $this->app->db->exec('UPDATE pme_jobs SET target=? WHERE id=?', [$company,$id]);
                    while ($workflow['status'] === 'pending') {
                        $step = $workflow['steps'][$workflow['step_index']];
                        $progress('prepare', $step['label']);
                        $workflow = $wizard->advance($actor, $workflow['id']);
                    }
                    if ($workflow['status'] !== 'done') {
                        throw new Failure('restore_create_failed', 'A preparação da nova empresa falhou. Consulte o log de provisionamento.');
                    }
                    (new ExternalRecovery($this->app))->restore($actor, $company, $source, null, $state['name'], $plan['source_key'], $progress);
                } elseif ($plan['kind'] === 'external') {
                    $source = new ExternalSql($path, $plan['extension']);
                    (new ExternalRecovery($this->app))->restore($actor, $company, $source, $plan['connection'], $plan['confirmation'], $plan['source_key'], $progress);
                } else {
                    $backup = $this->backupPath($company, $plan);
                    $recovery = new Recovery($this->app);
                    if ($plan['connection'] === null) {
                        $recovery->restoreCurrent($actor, $company, $backup, $plan['confirmation'], $progress);
                    } else {
                        $c = (new CompanyManager($this->app))->managed($actor, $company);
                        $prefix = $plan['prefix'] === '' && $c['mode'] === 'database' ? $this->app->config['native_prefix'] : $plan['prefix'];
                        $recovery->restore($company, $backup, $plan['connection'], $prefix, $plan['update_id'] ?: null, $progress);
                    }
                }
                $state['imported'] = true;
            }
            $progress('schema');
            if (empty($plan['update_id'])) {
                $release = (new CoreMaintenance($this->app))->ensure($company);
                $progress('schema', 'Esquema '.$release['version'].' verificado. Conferindo os módulos disponíveis.');
                $maintenance = new ModuleMaintenance($this->app);
                $maintenance->ensure($company, true, false);
                $maintenance->verifyRestoredModules($company, $release['root']);
            } else {
                $release = (new CompanyManager($this->app))->release();
            }
            $progress('verify');
            $c = $this->app->catalog->company($company);
            (new Adapter($this->app))->verify($c, $release['root']);
            if ($c['status'] !== 'suspended' || (int)$c['schema_version'] !== (int)$release['version']) {
                throw new Failure('restore_verify', 'O banco precisa atingir a versão publicada antes da liberação.');
            }
            if ($plan['kind'] === 'create') {
                $this->finishCreation($actor, $c, $plan);
            }
            $state['detail'] = 'Esquema '.$release['version'].' validado. A empresa está suspensa para conferência.';
            if (!empty($plan['update_id'])) { $state['detail'] .= ' Retome o plano de atualização no painel.'; }
            $result = 'done';
        } catch (\Throwable $e) {
            $error = $e instanceof Failure ? $e->reason : 'restore_failed';
            $state['detail'] = $e instanceof Failure ? $e->getMessage() : 'A restauração falhou. Consulte o diagnóstico nos logs.';
            if (($plan['kind'] ?? '') === 'create' && $company !== $id) {
                $this->app->db->exec("UPDATE pme_companies SET error_code='restore_creation_pending' WHERE id=? AND status='suspended' AND error_code IS NULL", [$company]);
            }
            (new ExecutionLog($this->app))->record('restore.'.$state['phase'], 'failed', $job['actor_id'], $company === $id ? null : $company, $plan['organization'] ?? null, $id, ExecutionLog::exception($e));
        } finally {
            $this->app->db->transaction(function () use ($id,$state,$error,$result) {
                $this->app->db->exec('UPDATE pme_jobs SET status=?,result=?,error_code=?,finished_at=? WHERE id=?',
                    [$result,json_encode($state, JSON_THROW_ON_ERROR),$error,time(),$id]);
                if ($result === 'done' || empty($state['imported'])) {
                    $this->app->db->exec('DELETE FROM pme_settings WHERE name=?', ['restore:'.$id]);
                }
            });
            if ($path && is_file($path)) { unlink($path); }
        }
        return true;
    }

    private function finishCreation(array $actor, array $company, array $plan): void
    {
        $lock = new AdvisoryLock($this->app, 'company:'.$company['id']);
        $connection = $this->app->vault->open($company['secrets'])['connection'];
        $pdo = $this->app->storage('database')->connect($connection);
        $bindings = (new InitialAdministrator($this->app))->install($actor, $company, $pdo, $plan['administrator']);
        (new CompanyManager($this->app))->writeSettings($company, $plan['settings']);
        $this->app->db->transaction(function () use ($company, $bindings) {
            foreach ($bindings as [$user,$staff]) {
                $this->app->db->exec('INSERT INTO pme_memberships(company_id,user_id,staff_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE staff_id=VALUES(staff_id),active=1', [$company['id'],$user,$staff]);
            }
            $this->app->db->exec('UPDATE pme_companies SET error_code=NULL WHERE id=?', [$company['id']]);
        });
    }

    private function backupPath(string $company, array $plan): string
    {
        if (!empty($plan['update_id'])) {
            $row = $this->app->db->one('SELECT backup FROM pme_update_steps WHERE update_id=? AND company_id=?', [$plan['update_id'],$company]);
            $backup = $row['backup'] ?? null;
        } else {
            $row = $this->app->db->one("SELECT result FROM pme_jobs WHERE id=? AND target=? AND type='backup' AND status='done'", [$plan['backup_id'],$company]);
            $backup = $row ? (json_decode($row['result'], true, 64, JSON_THROW_ON_ERROR)['backup'] ?? null) : null;
        }
        if (!$backup || !is_file($backup)) {
            throw new Failure('backup', 'Backup concluído não encontrado para esta empresa.');
        }
        return $backup;
    }

    private function job(string $id): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) { throw new Failure('restore_missing', 'Restauração não encontrada.', 404); }
        return $this->app->db->one("SELECT * FROM pme_jobs WHERE type='restore' AND id=?", [$id])
            ?? throw new Failure('restore_missing', 'Restauração não encontrada.', 404);
    }

    private function uploadPath(string $id, string $extension): string
    {
        return $this->app->state('restore-uploads/'.$id.'.'.$extension);
    }

    private function assertAdmin(array $actor): void
    {
        if (empty($actor['platform_admin'])) {
            throw new Failure('platform_admin', 'Esta restauração exige administrador global.', 403);
        }
    }
}
