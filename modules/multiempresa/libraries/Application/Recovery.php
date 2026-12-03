<?php

declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\{Id, Failure};
use Multiempresa\Infrastructure\{AdvisoryLock, Files, MySqlStorage};
use Multiempresa\Perfex\Adapter;

/** Company-level restore. Global upgrades use their own per-step recovery protocol. */
final class Recovery
{
    public function __construct(private App $app)
    {
    }

    /** Restore a recorded company backup with its saved exclusive connection. */
    public function restoreCurrent(array $actor, string $company, string $backup, string $confirmation, ?\Closure $progress = null): array
    {
        $c = $this->app->catalog->company($company);
        $this->app->catalog->assertManager($actor, $c['organization_id']);
        $organization = new AdvisoryLock($this->app, 'organization:'.$c['organization_id']);
        $control = new AdvisoryLock($this->app, 'updates');
        $lock = new AdvisoryLock($this->app, 'company:'.$company);
        $c = $this->app->catalog->company($company);
        if ($c['status'] !== 'suspended' || !(int)$c['organization_active'] || $c['mode'] !== 'database') {
            throw new Failure('restore_state', 'Para usar a conexão cadastrada, suspenda a empresa com banco exclusivo em uma organização ativa.');
        }
        if (!hash_equals($c['name'], trim($confirmation))) {
            throw new Failure('restore_confirmation', 'Digite o nome da empresa de destino para confirmar.');
        }
        if ($this->app->db->one('SELECT name FROM pme_settings WHERE name IN (?,?)', ['external-files:'.$company,'core:'.$company])) {
            throw new Failure('restore_pending', 'Conclua a recuperação anterior antes de restaurar este backup.');
        }
        $path = realpath($backup);
        $directory = realpath($this->app->state('backups/'.$company));
        if (!$path || !$directory || !is_file($path) || !str_starts_with($path, $directory.'/')) {
            throw new Failure('backup', 'Backup da empresa indisponível.');
        }
        $checksum = hash_file('sha256', $path);
        $secrets = $this->app->vault->open($c['secrets']);
        $connection = $secrets['connection'];
        $storage = $this->app->storage('database');
        $pdo = $storage->connect($connection);
        if (MySqlStorage::isSameDatabase($pdo, $this->app->db->pdo)
            || $this->app->db->one('SELECT id FROM pme_companies WHERE storage_identity=? AND id<>?', [MySqlStorage::identity($connection),$company])) {
            throw new Failure('storage_overlap', 'A restauração requer um banco de uso exclusivo desta empresa.');
        }
        $target = new ExternalRestoreTarget($this->app, $c, $pdo);
        $previous = $target->settle();
        if (($previous['kind'] ?? '') === 'backup' && $previous['source_checksum'] === $checksum) {
            return $previous;
        }
        $manager = new CompanyManager($this->app);
        $manager->assertEditable($c);
        $release = $manager->release();
        $prefix = $c['table_prefix'];
        $files = $this->app->state('recovery/'.Id::new());
        $state = [];
        try {
            $manifest = (new Backups($this->app))->restoreEmpty($path, $connection, $prefix, $files, $company,
                function (\PDO $destination, array $tables) use ($actor,$connection,$prefix,$target,$files,$progress,&$state): string {
                    (new DatabaseProvisioning($this->app))->validateApplicationPermissions($destination, 'database', $connection['database'], $prefix, $tables, true);
                    $progress?->__invoke('backup');
                    $state = $target->prepare($actor, $tables, $files);
                    $progress?->__invoke('import');
                    return $state['stage'];
                }, $progress);
            $version = (int)$pdo->query('SELECT version FROM `'.$state['stage'].'migrations`')->fetchColumn();
            if ($version !== (int)$manifest['schema_version'] || $version < 320 || $version > (int)$release['version']) {
                throw new Failure('restore_version', 'O esquema do backup é incompatível com a versão publicada.');
            }
            $staged = $state['stage'];
            if ($pdo->query('SELECT company_id FROM `'.$staged.'pme_owner` WHERE id=1')->fetchColumn() !== $company) {
                throw new Failure('storage_owner', 'O backup não pertence a esta empresa.');
            }
            if (!hash_equals($release['fingerprint'], Adapter::inspect($release['root'])['fingerprint'])) {
                throw new Failure('release_changed', 'A versão publicada mudou durante a restauração. Tente novamente.');
            }
            if ($version === (int)$release['version']) {
                (new Adapter($this->app))->verify(array_replace($c, ['table_prefix'=>$staged]), $release['root']);
            }
            if (isset($manifest['encryption_key'])) {
                $secrets['encryption_key'] = $manifest['encryption_key'];
            }
            $result = ['kind'=>'backup','source_checksum'=>$checksum,'migration_required'=>$version < (int)$release['version']];
            $progress?->__invoke('switch');
            $target->replace($state);
            $this->app->db->transaction(function () use ($actor,$company,$c,$pdo,$prefix,$version,$secrets,$manifest,$target,$state,$result) {
                $this->app->db->exec('UPDATE pme_companies SET secrets=?,schema_version=?,error_code=NULL WHERE id=?', [$this->app->vault->seal($secrets),$version,$company]);
                foreach (['pme_sessions','pme_tickets'] as $table) {
                    $this->app->db->exec('DELETE FROM '.$table.' WHERE company_id=?', [$company]);
                }
                $this->app->db->exec('DELETE FROM pme_switch_tickets WHERE source_company=? OR target_company=?', [$company,$company]);
                $this->app->db->exec('UPDATE pme_tokens SET revoked=1 WHERE company_id=?', [$company]);
                $linked = $this->app->catalog->remapRestoredMemberships($c, $pdo, $prefix);
                $this->app->db->exec('UPDATE pme_modules SET active=0 WHERE company_id=?', [$company]);
                foreach ($manifest['modules'] ?? [] as $module) {
                    $this->app->db->exec('INSERT INTO pme_modules(company_id,name,fingerprint,active,approved_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE fingerprint=VALUES(fingerprint),active=VALUES(active),approved_by=VALUES(approved_by)', [$company,$module['name'],$module['fingerprint'],$module['active'],$module['approved_by']]);
                }
                $this->app->audit->log('company.restore_verified', $actor['id'], $company, ['target_prefix'=>$prefix,'memberships'=>$linked,'saved_connection'=>true]);
                $target->committed($state, $result);
            });
        } catch (\Throwable $error) {
            $target->settle();
            throw $error;
        }
        $target->settle();
        return $result;
    }

    public function restore(string $company, string $backup, array $connection, string $prefix, ?string $updateId = null, ?\Closure $progress = null): void
    {
        $control = new AdvisoryLock($this->app, 'updates');
        $lock = new AdvisoryLock($this->app, 'company:'.$company);
        ExternalRestoreTarget::assertIdle($this->app, $company);
        $c = $this->app->catalog->company($company);
        $gate = $this->app->db->one('SELECT * FROM pme_gate WHERE id=1');
        $update=null; $step=null;
        if ($updateId !== null) {
            $update=$this->app->db->one("SELECT * FROM pme_updates WHERE id=? AND status IN ('failed','running')",[$updateId]);
            $step=$this->app->db->one("SELECT * FROM pme_update_steps WHERE update_id=? AND company_id=? AND status IN ('failed','migrating')",[$updateId,$company]);
            if (!$update || !$step || $gate['state']!=='maintenance' || $update['source_release']!==$gate['release_id'] || $step['backup']!==$backup || !hash_equals((string)$step['checksum'],hash_file('sha256',$backup))) {
                throw new Failure('restore_update','Etapa de recuperação ou backup inválido.');
            }
        } elseif ($gate['state'] !== 'active' || !in_array($c['status'], ['maintenance', 'suspended'], true)) {
            throw new Failure('restore_state', 'Suspenda a empresa antes de restaurar.');
        }
        Id::prefix($prefix, $c['mode']);
        $identity = MySqlStorage::identity($connection);
        $storage = $this->app->storage($c['mode']);
        $destination = $storage->connect($connection);
        $nativePrefix = $this->app->config['native_prefix'];
        if (MySqlStorage::isSameDatabase($destination, $this->app->db->pdo)
            && ($c['mode'] === 'database' || str_starts_with($prefix, $nativePrefix) || str_starts_with($nativePrefix, $prefix))) {
            throw new Failure('primary_protected', 'O banco da instalação principal está protegido.', 403);
        }
        $storage->validate($connection, $prefix);
        foreach ($this->app->db->all('SELECT id,mode,table_prefix FROM pme_companies WHERE storage_identity=?', [$identity]) as $other) {
            if ($c['mode'] === 'database' || $other['mode'] === 'database' || str_starts_with($prefix, $other['table_prefix']) || str_starts_with($other['table_prefix'], $prefix)) {
                throw new Failure('storage_overlap', 'O destino da restauração está reservado. Use outro banco ou prefixo.');
            }
        }
        $files = $this->app->state('recovery/'.Id::new());
        $progress?->__invoke('import');
        $manifest = (new Backups($this->app))->restoreEmpty($backup, $connection, $prefix, $files, $company, null, $progress);
        if ($manifest['company_id'] !== $company) {
            throw new Failure('restore_company', 'Backup pertence a outra empresa. O destino restaurado permanece sem vínculo.');
        }
        $release = $this->app->db->one('SELECT * FROM pme_releases WHERE id=?', [$gate['release_id']]);
        $secrets = $this->app->vault->open($c['secrets']);
        $secrets['connection'] = $connection;
        if (isset($manifest['encryption_key'])) {
            $secrets['encryption_key'] = $manifest['encryption_key'];
        }
        $replacement = array_replace($c, ['secrets' => $this->app->vault->seal($secrets), 'table_prefix' => $prefix]);
        $version = (int)$destination->query('SELECT version FROM `'.$prefix.'migrations`')->fetchColumn();
        if (!$release || $version !== (int)$manifest['schema_version'] || $version < 320 || $version > (int)$release['version']
            || ($updateId !== null && $version !== (int)$release['version'])
            || $destination->query('SELECT company_id FROM `'.$prefix.'pme_owner` WHERE id=1')->fetchColumn() !== $company) {
            throw new Failure('restore_version', 'O esquema ou a identificação do backup é incompatível com o destino publicado.');
        }
        if ($version === (int)$release['version']) {
            (new Adapter($this->app))->verify($replacement, $release['root']);
        }
        $progress?->__invoke('switch');
        $companyFiles = $this->app->state('companies/'.$company);
        Files::mkdir($companyFiles);
        foreach (['uploads', 'media', 'modules', 'extensions'] as $kind) {
            $dest = $companyFiles.'/'.$kind;
            if (is_dir($dest) && !rename($dest, $dest.'.before-recovery-'.Id::new())) {
                throw new Failure('restore_files', 'Falha ao preservar os anexos atuais. A empresa permanece bloqueada.');
            }
            if (is_dir($files.'/'.$kind)) {
                if (!rename($files.'/'.$kind, $dest)) {
                    throw new Failure('restore_files', 'Falha ao disponibilizar anexos restaurados. A empresa permanece bloqueada.');
                }
            } else {
                Files::mkdir($dest);
            }
        }
        $this->app->db->transaction(function () use ($company, $c, $replacement, $prefix, $identity, $manifest, $updateId, $version, $destination) {
            if ($c['storage_identity'] !== $identity) {
                (new Resources($this->app))->preserveDatabase($c, Id::new());
            }
            $this->app->db->exec('UPDATE pme_companies SET secrets=?,table_prefix=?,storage_identity=?,schema_version=?,error_code=NULL WHERE id=?', [$replacement['secrets'], $prefix, $identity, $version, $company]);
            $this->app->db->exec('UPDATE pme_modules SET active=0 WHERE company_id=?', [$company]);
            $this->app->db->exec('DELETE FROM pme_sessions WHERE company_id=?', [$company]);
            $this->app->db->exec('UPDATE pme_tokens SET revoked=1 WHERE company_id=?', [$company]);
            $this->app->db->exec('DELETE FROM pme_tickets WHERE company_id=?', [$company]);
            $this->app->db->exec('DELETE FROM pme_switch_tickets WHERE source_company=? OR target_company=?', [$company,$company]);
            $this->app->catalog->remapRestoredMemberships($c,$destination,$prefix);
            foreach ($manifest['modules'] ?? [] as $module) {
                $this->app->db->exec('INSERT INTO pme_modules(company_id,name,fingerprint,active,approved_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE fingerprint=VALUES(fingerprint),active=VALUES(active),approved_by=VALUES(approved_by)', [$company, $module['name'], $module['fingerprint'], $module['active'], $module['approved_by']]);
            }
            if ($updateId !== null) {
                $this->app->db->exec("UPDATE pme_update_steps SET status='pending',error_code=NULL WHERE update_id=? AND company_id=?",[$updateId,$company]);
                $this->app->db->exec("UPDATE pme_updates SET status='running' WHERE id=?",[$updateId]);
            }
            // Suspension requires an explicit operator activation after inspection.
            $this->app->db->exec("UPDATE pme_companies SET status='suspended' WHERE id=?", [$company]);
            $this->app->audit->log('company.restore_verified', null, $company, ['target_prefix' => $prefix]);
        });
    }
}
