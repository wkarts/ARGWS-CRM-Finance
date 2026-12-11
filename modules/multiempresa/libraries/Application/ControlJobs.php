<?php

declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Infrastructure\AdvisoryLock;
use Multiempresa\Perfex\Adapter;
use Multiempresa\Domain\Failure;

final class ControlJobs
{
    public function __construct(private App $app)
    {
    }
    public function queueBackup(array $actor, string $company, string $when = ''): string
    {
        $c = $this->app->catalog->company($company);
        $this->app->catalog->assertManager($actor, $c['organization_id']);
        if (!in_array($c['status'], ['active','suspended'], true)) {
            throw new Failure('backup_state', 'A empresa precisa estar ativa ou suspensa para solicitar um backup.');
        }
        $at = null;
        if ($when !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $when);
            if (!$date || $date->format('Y-m-d\\TH:i') !== $when || $date->getTimestamp() <= time()) {
                throw new Failure('backup_schedule', 'Informe uma data e hora futuras para agendar o backup.');
            }
            $at = $date->getTimestamp();
        }
        $id = \Multiempresa\Domain\Id::new();
        $this->app->db->exec("INSERT INTO pme_jobs(id,type,target,actor_id,status,created_at,scheduled_at) VALUES(?,'backup',?,?,?,?,?)",
            [$id,$company,$actor['id'],$at === null ? 'pending' : 'scheduled',time(),$at]);
        return $id;
    }

    public function runOne(): bool
    {
        try {
            $lock = new AdvisoryLock($this->app, 'control-jobs');
        } catch (Failure $e) {
            if ($e->reason === 'operation_busy') {
                return false;
            }
            throw $e;
        }
        foreach ($this->app->db->all("SELECT * FROM pme_jobs WHERE status='running' AND type='backup'") as $interrupted) {
            $previous = json_decode($interrupted['result'] ?? '', true)['previous_status'] ?? null;
            if (in_array($previous, ['active','suspended'], true)) {
                $this->app->db->exec("UPDATE pme_companies SET status=?,error_code=NULL WHERE id=? AND status='maintenance' AND error_code=?",
                    [$previous,$interrupted['target'],'backup:'.$interrupted['id']]);
            }
        }
        // A prior process may have died in a DDL operation. Do not repeat it automatically.
        $this->app->db->exec("UPDATE pme_jobs SET status='interrupted',error_code='worker_interrupted' WHERE status='running' AND type NOT IN ('restore','module_change','company_import','company_bulk')");
        $j = $this->app->db->one("SELECT * FROM pme_jobs
            WHERE (status='pending' OR (type='backup' AND status='scheduled' AND scheduled_at<=?))
            AND type NOT IN ('restore','module_change','company_import','company_bulk')
            ORDER BY COALESCE(scheduled_at,created_at),id LIMIT 1",[time()]);
        if (!$j) {
            return false;
        }
        $this->app->db->exec("UPDATE pme_jobs SET status='running',started_at=? WHERE id=?", [time(),$j['id']]);
        try {
            $actor = $this->app->auth->refresh($j['actor_id']);
            $result = [];
            if ($j['type'] === 'update') {
                if (!(int)$actor['platform_admin']) {
                    throw new Failure('platform_admin', 'Permissão global revogada.');
                }
                (new Updates($this->app, new Adapter($this->app)))->execute($j['target']);
            } elseif ($j['type'] === 'backup') {
                $control = new AdvisoryLock($this->app, 'updates');
                $c = $this->app->catalog->company($j['target']);
                ExternalRestoreTarget::assertIdle($this->app, $c['id']);
                $this->app->catalog->assertManager($actor, $c['organization_id']);
                if (!in_array($c['status'], ['active','suspended'], true)) {
                    throw new Failure('backup_state', 'Empresa não está pronta para backup.');
                }
                $gate = $this->app->db->one('SELECT state FROM pme_gate WHERE id=1');
                if ($gate['state'] !== 'active') {
                    throw new Failure('maintenance', 'Existe manutenção global.');
                }
                $marker = 'backup:'.$j['id'];
                $this->app->db->transaction(function () use ($j,$c,$marker) {
                    $this->app->db->exec('UPDATE pme_jobs SET result=? WHERE id=?', [json_encode(['previous_status'=>$c['status']]),$j['id']]);
                    $this->app->db->exec("UPDATE pme_companies SET status='maintenance',error_code=? WHERE id=?", [$marker,$c['id']]);
                });
                try {
                    $result['backup'] = (new Backups($this->app))->create($c['id']);
                } finally {
                    $this->app->db->exec("UPDATE pme_companies SET status=?,error_code=NULL WHERE id=? AND status='maintenance' AND error_code=?", [$c['status'],$c['id'],$marker]);
                }
            } else {
                throw new Failure('job_type', 'Rotina desconhecida.');
            }
            $this->app->db->exec("UPDATE pme_jobs SET status='done',finished_at=?,result=? WHERE id=?", [time(),json_encode($result, JSON_THROW_ON_ERROR),$j['id']]);
        } catch (\Throwable $e) {
            $this->app->db->exec("UPDATE pme_jobs SET status='failed',finished_at=?,error_code=? WHERE id=?", [time(),$e instanceof Failure ? $e->reason : 'job_failed',$j['id']]);
            $this->app->audit->log('job.failed', $j['actor_id'], null, ['job_id' => $j['id']]);
        }
        return true;
    }
}
