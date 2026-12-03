<?php

declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\{Failure,Id};
use Multiempresa\Infrastructure\{AdvisoryLock,ExternalSql,Files,MySqlStorage};
use Multiempresa\Perfex\{Adapter,TenantSchema};

final class ExternalRecovery
{
    public function __construct(private App $app)
    {
    }

    public function restore(array $actor, string $id, ExternalSql $source, ?array $connection, string $confirmation, string $key = '', ?\Closure $progress = null): array
    {
        if (empty($actor['platform_admin'])) {
            throw new Failure('platform_admin', 'A restauração de SQL externo exige um administrador global.', 403);
        }
        $scope = $this->app->catalog->company($id);
        $organization = new AdvisoryLock($this->app, 'organization:'.$scope['organization_id']);
        $control = new AdvisoryLock($this->app, 'updates');
        $lock = new AdvisoryLock($this->app, 'company:'.$id);
        $company = $this->app->catalog->company($id);
        if ($company['status'] !== 'suspended' || !(int)$company['organization_active']) {
            throw new Failure('restore_state', 'Suspenda a empresa secundária em uma organização ativa antes de restaurar.');
        }
        if (!hash_equals($company['name'], trim($confirmation))) {
            throw new Failure('restore_confirmation', 'Digite o nome da empresa de destino para confirmar.');
        }
        if ($key !== '' && strlen($key) !== 32) {
            throw new Failure('encryption_key', 'Informe a APP_ENC_KEY original com 32 caracteres.');
        }
        if ($this->app->db->one('SELECT name FROM pme_settings WHERE name=?', ['core:'.$id])) {
            throw new Failure('restore_pending', 'Conclua a recuperação de atualização pendente antes de trocar o banco.');
        }

        $this->recoverFiles($id);
        $secret = $this->app->vault->open($company['secrets']);
        $driver = $this->app->storage('database');
        $current = null;
        if ($connection === null || $this->app->db->one('SELECT name FROM pme_settings WHERE name=?', ['external-sql:'.$id])) {
            if ($company['mode'] !== 'database') {
                throw new Failure('restore_exclusive', 'Para usar o banco cadastrado, a empresa precisa ter banco exclusivo. Informe um banco vazio para este backup.');
            }
            $saved = $driver->connect($secret['connection']);
            if (MySqlStorage::isSameDatabase($saved, $this->app->db->pdo)) {
                throw new Failure('primary_protected', 'O banco da instalação principal está protegido.', 403);
            }
            $current = new ExternalRestoreTarget($this->app, $company, $saved);
            if ($completed = $current->settle()) {
                if (($completed['kind'] ?? 'sql') === 'sql') {
                    return $completed;
                }
            }
            if ($connection !== null) {
                $current = null;
            }
        }
        $manager = new CompanyManager($this->app);
        $manager->assertEditable($company);
        $release = $manager->release();
        $actual = Adapter::inspect($release['root']);
        if ((int)$release['version'] !== $actual['version'] || !hash_equals($release['fingerprint'], $actual['fingerprint'])) {
            throw new Failure('release_changed', 'A versão publicada mudou. Aguarde a sincronização do Perfex antes de restaurar.', 409);
        }
        $prefix = Id::prefix($current ? $company['table_prefix'] : $this->app->config['native_prefix']);
        $connection ??= $secret['connection'];
        $pdo = $saved ?? null;
        if (!$current) {
            $pdo = $driver->connect($connection);
        }
        $identity = MySqlStorage::identity($connection);
        if (MySqlStorage::isSameDatabase($pdo, $this->app->db->pdo)) {
            throw new Failure('primary_protected', 'O banco da instalação principal está protegido.', 403);
        }
        if ($this->app->db->one('SELECT id FROM pme_companies WHERE storage_identity=? AND id<>?', [$identity,$id])
            || (!$current && ($identity === $company['storage_identity'] || $driver->tables($pdo, '')))) {
            throw new Failure('restore_not_empty', 'Informe um banco exclusivo novo e vazio, diferente dos bancos já vinculados.');
        }
        $driver->validate($connection, $prefix);
        $plan = $source->inspect();
        $services = new DatabaseProvisioning($this->app);
        $suffixes = array_merge(array_values($plan['tables']), ['pme_owner','pme_inbox','pme_bootstrap']);
        $services->validateApplicationPermissions($pdo, 'database', $connection['database'], $prefix, $suffixes, $current !== null);

        try {
            if ($current) { $progress?->__invoke('backup'); }
            $state = $current ? $current->prepare($actor, $suffixes) : [];
            $progress?->__invoke('import');
            $working = $state['stage'] ?? $prefix;
            $report = $source->import($pdo, $plan, $working, $current !== null, $progress);
            $versions = $pdo->query('SELECT version FROM `'.$working.'migrations`')->fetchAll(\PDO::FETCH_COLUMN);
            if (count($versions) !== 1 || !ctype_digit((string)$versions[0]) || (int)$versions[0] < 320) {
                throw new Failure('restore_schema', 'O SQL deve conter uma versão válida do Perfex 3.2 ou posterior.');
            }
            $version = (int)$versions[0];
            if ($version > (int)$release['version']) {
                throw new Failure('restore_version', 'O SQL usa o esquema '.$version.' e o Perfex publicado usa '.$release['version'].'. Atualize o Perfex antes de vincular esse backup.');
            }
            TenantSchema::install($pdo, $working, $id);
            $pdo->exec("UPDATE `{$working}modules` SET active=0");
            $pdo->exec("DELETE FROM `{$working}modules` WHERE module_name='multiempresa'");
            $option = $pdo->prepare("UPDATE `{$working}options` SET value=? WHERE name=?");
            $option->execute([$company['name'], 'companyname']);
            $option->execute([Id::token(), 'cronkey']);
            $replacement = $this->app->vault->seal(array_replace($secret, [
                'connection'=>$connection, 'encryption_key'=>$key === '' ? $secret['encryption_key'] : $key,
            ]));
            if (!hash_equals($release['fingerprint'], Adapter::inspect($release['root'])['fingerprint'])) {
                throw new Failure('release_changed', 'A versão publicada mudou durante a importação. O banco anterior continua vinculado.');
            }
            if ($version === (int)$release['version']) {
                (new Adapter($this->app))->verify(array_replace($company,['secrets'=>$replacement,'mode'=>'database','table_prefix'=>$working]), $release['root']);
            }
            $report += ['version'=>$version,'target_prefix'=>$prefix,'migration_required'=>$version < (int)$release['version'],'saved_connection'=>$current !== null];
            $progress?->__invoke('switch');
            if ($current) {
                $current->replace($state);
            }
            $this->publish($actor, $company, $pdo, $prefix, $replacement, $identity, $report, $current, $state);
        } catch (\Throwable $e) {
            $this->app->audit->log('company.external_restore_failed', $actor['id'], $id, ['reason'=>$e instanceof Failure ? $e->reason : 'external_restore']);
            if ($current) {
                $current->settle();
            }
            if ($e instanceof Failure) {
                throw $e;
            }
            throw new Failure('external_restore', $current ? 'A importação não foi concluída. Os dados do banco atual foram preservados.' : 'A importação não foi concluída. O banco anterior continua vinculado; o destino novo pode conter tabelas parciais.');
        }
        if ($current) {
            $current->settle();
        }
        return $report;
    }

    private function publish(array $actor, array $company, \PDO $pdo, string $prefix, string $replacement, string $identity, array $report, ?ExternalRestoreTarget $current, array $state): void
    {
        $id = $company['id'];
        $attempt = Id::new();
        $currentFiles = $this->app->state('companies/'.$id);
        $archivedFiles = $this->archivedFiles($id, $attempt);
        try {
            if (is_dir($currentFiles)) {
                Files::mkdir(dirname($archivedFiles));
                $this->app->db->exec('INSERT INTO pme_settings(name,value) VALUES(?,?)', ['external-files:'.$id,$attempt]);
                if (!rename($currentFiles, $archivedFiles)) {
                    throw new Failure('restore_files', 'Não foi possível separar os arquivos da base anterior.');
                }
            }
            $this->app->db->transaction(function () use ($actor,$company,$id,$attempt,$prefix,$replacement,$identity,$report,$pdo,$current,$state) {
                if (!$current) {
                    (new Resources($this->app))->preserveDatabase($company, $attempt);
                }
                $this->app->db->exec("UPDATE pme_companies SET mode='database',table_prefix=?,storage_identity=?,secrets=?,schema_version=?,status='suspended',error_code=NULL WHERE id=?", [$prefix,$identity,$replacement,$report['version'],$id]);
                foreach (['pme_sessions','pme_tickets'] as $table) {
                    $this->app->db->exec('DELETE FROM '.$table.' WHERE company_id=?', [$id]);
                }
                // Keep the central catalog. External SQL cannot grant permissions or activate modules.
                $this->app->db->exec('UPDATE pme_modules SET active=0 WHERE company_id=?', [$id]);
                $this->app->db->exec('DELETE FROM pme_switch_tickets WHERE source_company=? OR target_company=?', [$id,$id]);
                $linked = $this->app->catalog->remapRestoredMemberships($company, $pdo, $prefix);
                $this->app->db->exec('UPDATE pme_tokens SET revoked=1 WHERE company_id=?', [$id]);
                $this->app->db->exec('DELETE FROM pme_settings WHERE name=?', ['external-files:'.$id]);
                $this->app->audit->log('company.external_restore', $actor['id'], $id, $report+['memberships'=>$linked]);
                if ($current) {
                    $current->committed($state, $report);
                }
            });
        } catch (\Throwable $e) {
            $this->recoverFiles($id);
            throw $e;
        }
    }

    private function archivedFiles(string $id, string $attempt): string
    {
        return $this->app->state('backups/'.$id.'/before-sql-'.$attempt.'/files');
    }

    /** Recover an archive move left unfinished by a failed or interrupted commit. */
    private function recoverFiles(string $id): void
    {
        $setting = 'external-files:'.$id;
        $move = $this->app->db->one('SELECT value FROM pme_settings WHERE name=?', [$setting]);
        if (!$move) {
            return;
        }
        if (!preg_match('/\A[a-f0-9]{32}\z/', $move['value'])) {
            throw new Failure('restore_files', 'A movimentação anterior de arquivos precisa ser revisada.');
        }
        $archive = $this->archivedFiles($id, $move['value']);
        $current = $this->app->state('companies/'.$id);
        if (is_dir($archive) && (file_exists($current) || !rename($archive, $current))) {
            throw new Failure('restore_files', 'A vinculação foi cancelada. Os arquivos anteriores foram preservados no diretório privado de backups.');
        }
        $this->app->db->exec('DELETE FROM pme_settings WHERE name=?', [$setting]);
    }
}
