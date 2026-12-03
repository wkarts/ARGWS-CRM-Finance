<?php
declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\{Failure, Id};
use Multiempresa\Infrastructure\{AdvisoryLock, Process};

/** Looks up and creates each company through the standard provisioning workflow. */
final class CompanyImport
{
    public const LIMIT = 50;
    private const TYPE = 'company_import';
    private const ADDRESS = ['cep','street','number','city','state'];
    private const IN_PROGRESS = ['pending', 'running'];

    public function __construct(private App $app) {}

    public function enqueue(array $actor, string $organization, string $input, bool $provision, bool $activateModules): array
    {
        $this->app->catalog->assertManager($actor, $organization);
        if (!$this->app->db->one('SELECT id FROM pme_organizations WHERE id=? AND active=1', [$organization])) {
            throw new Failure('organization_inactive', 'Selecione uma organização ativa.');
        }
        $settings = (new GlobalSettings($this->app))->get();
        if (!$settings['runtime']['php_available'] || !$settings['runtime']['process_available'] || !is_executable('/bin/sh')) {
            throw new Failure('php_cli', 'O cadastro em lote precisa do processamento em segundo plano. Confira o PHP CLI nas Configurações globais.', 503);
        }
        if ($provision) {
            $this->app->catalog->assertUserOrganization($actor['id'], $organization);
            if ($settings['database']['operation'] !== 'automatic') {
                throw new Failure('batch_database_mode', 'Habilite o banco automático para provisionar em lote ou salve os cadastros para concluir depois.');
            }
        }
        if (strlen($input) > self::LIMIT * 80) {
            throw new Failure('batch_limit', 'Informe até '.self::LIMIT.' CNPJs por lote.');
        }
        $lines = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;\t]+/', $input)), static fn($value) => $value !== ''));
        if (!$lines || count($lines) > self::LIMIT) {
            throw new Failure('batch_limit', 'Informe de 1 a '.self::LIMIT.' CNPJs.');
        }
        $seen = [];
        $rows = [];
        foreach ($lines as $line) {
            try {
                $cnpj = CompanyProfile::cnpj($line);
                $row = ['cnpj'=>$cnpj, 'status'=>isset($seen[$cnpj]) ? 'duplicate' : 'pending'];
                if (isset($seen[$cnpj])) { $row['detail'] = 'Repetido na lista enviada.'; }
                $seen[$cnpj] = true;
            } catch (Failure $e) {
                $row = ['cnpj'=>mb_substr($line, 0, 35), 'status'=>'failed', 'detail'=>$e->getMessage()];
            }
            $rows[] = $row;
        }
        $scope = new AdvisoryLock($this->app, self::TYPE.':enqueue:'.$organization);
        $existing = $this->app->db->one("SELECT id FROM pme_jobs WHERE type=? AND target=? AND actor_id=? AND status IN ('pending','running') ORDER BY created_at,id LIMIT 1",
            [self::TYPE,$organization,$actor['id']]);
        if ($existing) {
            throw new Failure('batch_running', 'Já existe um lote em andamento nesta organização. Abra o último lote para acompanhá-lo.', 409);
        }
        $id = Id::new();
        $state = ['provision'=>$provision, 'activate_modules'=>$activateModules && $provision, 'rows'=>$rows];
        $this->app->db->exec("INSERT INTO pme_jobs(id,type,target,actor_id,status,created_at,result) VALUES(?,?,?,?,'pending',?,?)",
            [$id,self::TYPE,$organization,$actor['id'],time(),$this->encode($state)]);
        return $this->status($actor, $id);
    }

    public function status(array $actor, string $id): array
    {
        $job = $this->job($id);
        $this->app->catalog->assertManager($actor, $job['target']);
        return ['id'=>$id,'status'=>$job['status'],'organization_id'=>$job['target']]
            + json_decode($job['result'], true, 64, JSON_THROW_ON_ERROR);
    }

    public function latest(array $actor, string $organization): ?array
    {
        $this->app->catalog->assertManager($actor, $organization);
        $row = $this->app->db->one('SELECT id FROM pme_jobs WHERE type=? AND target=? AND actor_id=? ORDER BY created_at DESC,id DESC LIMIT 1',
            [self::TYPE,$organization,$actor['id']]);
        return $row ? $this->status($actor, $row['id']) : null;
    }

    public function launch(string $id): void
    {
        Process::background($this->app->config['php_binary'] ?? '', dirname(__DIR__, 2).'/scripts/company-import-worker.php', $id);
    }

    public function next(): ?string
    {
        return $this->app->db->one("SELECT id FROM pme_jobs WHERE type=? AND status IN ('pending','running') ORDER BY created_at,id LIMIT 1", [self::TYPE])['id'] ?? null;
    }

    public function run(string $id): bool
    {
        try { $lock = new AdvisoryLock($this->app, self::TYPE.':worker'); }
        catch (Failure $e) { if ($e->reason === 'operation_busy') { return false; } throw $e; }
        $job = $this->job($id);
        if (!in_array($job['status'], self::IN_PROGRESS, true)) { return false; }
        $state = json_decode($job['result'], true, 64, JSON_THROW_ON_ERROR);
        $this->app->db->exec("UPDATE pme_jobs SET status='running',started_at=COALESCE(started_at,?) WHERE id=?", [time(), $id]);
        try {
            $actor = $this->app->auth->refresh($job['actor_id']);
            $this->app->catalog->assertManager($actor, $job['target']);
            if ($state['provision']) {
                $this->app->catalog->assertUserOrganization($actor['id'], $job['target']);
            }
            foreach ($state['rows'] as &$row) {
                if (!in_array($row['status'], self::IN_PROGRESS, true)) { continue; }
                try {
                    $row['status'] = 'running';
                    $row['detail'] = 'Consultando o cadastro.';
                    $this->save($id, $state);
                    $this->create($job, $actor, $state, $row);
                } catch (\Throwable $error) {
                    if ($error instanceof Failure && $error->reason === 'operation_busy') {
                        $row['status'] = 'pending';
                        $row['detail'] = 'Aguardando a liberação de outra operação.';
                        $this->save($id, $state);
                        return false;
                    }
                    $row['status'] = 'failed';
                    $row['detail'] = $error instanceof Failure ? $error->getMessage() : 'Não foi possível concluir esta empresa. Consulte os logs do lote.';
                    (new ExecutionLog($this->app))->record('company.import', 'failed', $actor['id'], $row['company_id'] ?? null,
                        $job['target'], $id, ['cnpj'=>$row['cnpj']] + ExecutionLog::exception($error));
                }
                $this->save($id, $state);
            }
            unset($row);
            $this->finish($id, 'done', $state);
        } catch (\Throwable $error) {
            unset($row);
            $state['detail'] = $error instanceof Failure ? $error->getMessage() : 'O lote foi interrompido. Confira as empresas criadas e consulte os logs.';
            $this->finish($id, 'failed', $state);
            (new ExecutionLog($this->app))->record('company.import', 'failed', $job['actor_id'], null, $job['target'], $id, ExecutionLog::exception($error));
        }
        return true;
    }

    private function create(array $job, array $actor, array &$state, array &$row): void
    {
        $cnpj = $row['cnpj'];
        $organization = $job['target'];
        $key = hash('sha256', $job['id'].':'.$cnpj);
        $onboarding = new Onboarding($this->app);
        $saved = $this->app->db->one('SELECT id FROM pme_onboardings WHERE request_key=? AND organization_id=? AND actor_id=?',
            [$key,$organization,$actor['id']]);
        if ($saved) {
            $workflow = $onboarding->status($actor, $saved['id']);
        } else {
            $profiles = new CompanyProfile($this->app);
            $existing = $profiles->registeredCnpj($organization, $cnpj);
            if ($existing) {
                $row = ['cnpj'=>$cnpj,'status'=>'duplicate','name'=>$existing['name'],'company_id'=>$existing['id'],
                    'detail'=>'CNPJ já cadastrado nesta organização.'];
                return;
            }
            $lookup = new Lookups($this->app);
            $profile = $lookup->lookup($actor, 'cnpj', $cnpj, true)['fields'];
            if (empty($profile['legal_name'])) {
                throw new Failure('company_lookup', 'A consulta não retornou a razão social. Tente este CNPJ novamente.');
            }
            $profile['cnpj'] = $cnpj;
            if (in_array(mb_strtolower($profile['country'] ?? ''), ['', 'brasil', 'brazil'], true)) { $profile['country'] = 'BR'; }
            if (!empty($profile['cep']) && $this->missingAddress($profile)) {
                // Keep populated company data. A shared ZIP code cannot identify the building number.
                $address = $lookup->lookup($actor, 'cep', $profile['cep'])['fields'];
                foreach (['street','district','city','state','ibge'] as $field) {
                    if (empty($profile[$field]) && isset($address[$field])) { $profile[$field] = $address[$field]; }
                }
            }
            $missing = $this->missingAddress($profile);
            $draft = !$state['provision'] || $missing;
            $name = mb_strcut($profile['trade_name'] ?? $profile['legal_name'], 0, 190);
            $input = [
                'name'=>$name, 'slug'=>'cnpj-'.strtolower($cnpj), 'organization_id'=>$organization, 'profile'=>$profile,
                'request_key'=>$key, 'modules_reviewed'=>true, 'save_only'=>$draft,
                'admin_mode'=>$state['provision'] ? 'current' : 'new', 'grant_creator'=>false,
            ];
            if ($state['activate_modules'] && !$draft) {
                $defaults = (new GlobalSettings($this->app))->get()['modules']['defaults'];
                $compatible = array_column(array_filter((new CompanyManager($this->app))->modules(), static fn($module) => $module['compatible']), 'name');
                $input['activate_modules'] = array_values(array_intersect($defaults, $compatible));
            }
            $row['name'] = $name;
            $row['detail'] = 'Salvando o cadastro.';
            $this->save($job['id'], $state);
            $workflow = $onboarding->begin($actor, $input, false, true);
        }
        $row['company_id'] = $workflow['company_id'];
        $row['name'] = $workflow['company']['name'];
        while (in_array($workflow['status'], self::IN_PROGRESS, true)) {
            $row['detail'] = $workflow['steps'][$workflow['step_index']]['label'] ?? 'Preparando a empresa.';
            $this->save($job['id'], $state);
            $workflow = $onboarding->advance($actor, $workflow['id']);
        }
        $profile = (new CompanyProfile($this->app))->get($row['company_id']);
        $row['detail'] = match ($workflow['status']) {
            'done' => 'Empresa pronta para uso.',
            'draft' => $this->missingAddress($profile) ? 'Cadastro salvo. Confira os campos de endereço e conclua a implantação.' : 'Cadastro salvo para implantação posterior.',
            default => 'Implantação requer atenção. Abra o cadastro para consultar o diagnóstico.',
        };
        if (empty($profile['state_registration'])) { $row['detail'] .= ' A consulta não retornou inscrição estadual.'; }
        $row['status'] = match ($workflow['status']) {'done'=>'ready','draft'=>'draft',default=>'failed'};
    }

    private function missingAddress(array $profile): bool
    {
        return (bool) array_diff(self::ADDRESS, array_keys(array_filter($profile, static fn($value) => $value !== '')));
    }

    private function job(string $id): array
    {
        $job = preg_match('/\A[a-f0-9]{32}\z/', $id)
            ? $this->app->db->one('SELECT * FROM pme_jobs WHERE id=? AND type=?', [$id,self::TYPE]) : null;
        return $job ?? throw new Failure('batch_missing', 'Lote de empresas não encontrado.', 404);
    }

    private function save(string $id, array $state): void
    {
        $this->app->db->exec('UPDATE pme_jobs SET result=? WHERE id=?', [$this->encode($state),$id]);
    }

    private function finish(string $id, string $status, array $state): void
    {
        $this->app->db->exec('UPDATE pme_jobs SET result=?,status=?,finished_at=? WHERE id=?', [$this->encode($state),$status,time(),$id]);
    }

    private function encode(array $state): string
    {
        return json_encode($state, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
