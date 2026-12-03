<?php

declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\{Failure,Id};
use Multiempresa\Infrastructure\{Files,MySqlStorage};
use Multiempresa\Perfex\ModuleRuntime;

/** Stage and replace tables in the company's existing exclusive database. */
final class ExternalRestoreTarget
{
    private string $key;
    private const SNAPSHOT_DIRS = ['uploads','media','modules','extensions'];

    public function __construct(private App $app, private array $company, private \PDO $pdo)
    {
        $this->key = 'external-sql:'.$company['id'];
    }

    public static function assertIdle(App $app, string $company): void
    {
        if ($app->db->one('SELECT name FROM pme_settings WHERE name=?', ['external-sql:'.$company])) {
            throw new Failure('restore_pending', 'Conclua a restauração pendente antes de alterar a empresa.', 409);
        }
    }

    public function prepare(array $actor, array $suffixes, ?string $files = null): array
    {
        $version = $this->pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);
        $maria = stripos($version, 'MariaDB') !== false;
        if (!preg_match('/^(?:5\.5\.5-)?(\d+\.\d+\.\d+)/', $version, $match)
            || version_compare($match[1], $maria ? '10.6.1' : '8.0.0', '<')) {
            throw new Failure('restore_atomic', 'Para usar o banco atual, é necessário MySQL 8.0 ou MariaDB 10.6.1 ou posterior. Use um banco vazio em versões anteriores.');
        }
        $prefix = Id::prefix($this->company['table_prefix']);
        $owner = $prefix.'pme_owner';
        $tables = (new MySqlStorage())->tables($this->pdo, '');
        $fingerprint = $this->location();
        if (!in_array($owner, $tables, true)
            || $this->pdo->query('SELECT company_id FROM '.self::identifier($owner).' WHERE id=1')->fetchColumn() !== $this->company['id']) {
            throw new Failure('storage_owner', 'Não foi possível confirmar que o banco cadastrado pertence à empresa selecionada.');
        }
        foreach ($this->pdo->query('SELECT TABLE_SCHEMA,REFERENCED_TABLE_SCHEMA FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_NAME IS NOT NULL AND (TABLE_SCHEMA=DATABASE() OR REFERENCED_TABLE_SCHEMA=DATABASE())') as $key) {
            if ($key['TABLE_SCHEMA'] !== $fingerprint['name'] || $key['REFERENCED_TABLE_SCHEMA'] !== $fingerprint['name']) {
                throw new Failure('restore_foreign_scope', 'Uma dependência entre bancos impede a restauração no banco atual.');
            }
        }
        $token = substr(Id::new(), 0, 8);
        $stage = 'ps'.$token.'_';
        $archive = [];
        foreach ($tables as $index => $table) {
            if (!str_starts_with($table, $prefix)) {
                throw new Failure('restore_table_scope', 'O banco contém tabelas fora do padrão cadastrado. Use um banco exclusivo vazio para esta restauração.');
            }
            $archive[$table] = 'pa'.$token.'_'.$index;
        }
        $incoming = [];
        foreach ($suffixes as $suffix) {
            $incoming[Id::identifier($prefix.$suffix)] = Id::identifier($stage.$suffix);
        }
        if (array_intersect($tables, array_merge($archive, $incoming))) {
            throw new Failure('restore_names', 'Os nomes temporários conflitam com tabelas existentes. Tente novamente.');
        }
        if ($files !== null) {
            foreach (self::SNAPSHOT_DIRS as $kind) {
                $folder = $this->currentFiles().'/'.$kind;
                if (is_link($folder) || (file_exists($folder) && !is_dir($folder))) {
                    throw new Failure('restore_files', 'Uma pasta da empresa precisa ser revisada antes da restauração.');
                }
            }
        }
        $backup = (new Backups($this->app))->create($this->company['id']);
        $now = time();
        $this->app->db->exec("INSERT INTO pme_jobs(id,type,target,actor_id,status,created_at,started_at,finished_at,result) VALUES(?,'backup',?,?,'done',?,?,?,?)",
            [Id::new(),$this->company['id'],$actor['id'],$now,$now,$now,json_encode(['backup'=>$backup], JSON_THROW_ON_ERROR)]);
        $state = ['location'=>$fingerprint, 'owner'=>$owner, 'archive'=>$archive, 'incoming'=>$incoming, 'stage'=>$stage, 'backup'=>$backup, 'checksum'=>hash_file('sha256', $backup)];
        if ($files !== null) {
            $state['file_stage'] = $files;
            $state['file_archive'] = $files.'-previous';
            $state['old_dirs'] = array_values(array_filter(self::SNAPSHOT_DIRS, fn(string $kind): bool => is_dir($this->currentFiles().'/'.$kind)));
        }
        $this->save($state);
        return $state;
    }

    public function replace(array $state): void
    {
        $this->rename($state['archive'] + array_flip($state['incoming']));
        if (isset($state['file_stage'])) {
            Files::mkdir($this->currentFiles());
            Files::mkdir($state['file_archive']);
            foreach (self::SNAPSHOT_DIRS as $kind) {
                $target = $this->currentFiles().'/'.$kind;
                if (is_dir($target)) {
                    $this->move($target, $state['file_archive'].'/'.$kind);
                }
                $source = $state['file_stage'].'/'.$kind;
                if (is_dir($source)) {
                    $this->move($source, $target);
                }
            }
        }
    }

    /** Record the catalog commit together with the identity and session changes. */
    public function committed(array $state, array $report): void
    {
        $this->save($state + ['report'=>$report]);
    }

    /** Finish committed cleanup or put the previous tables back after an interruption. */
    public function settle(): ?array
    {
        $row = $this->app->db->one('SELECT value FROM pme_settings WHERE name=?', [$this->key]);
        if (!$row) {
            return null;
        }
        $state = $this->app->vault->open($row['value']);
        if ($state['location'] !== $this->location()) {
            throw new Failure('restore_location', 'O banco cadastrado mudou durante a restauração. Confira a conexão original.');
        }
        if (isset($state['report'])) {
            if (!is_file($state['backup']) || !hash_equals($state['checksum'], (string)hash_file('sha256', $state['backup']))) {
                throw new Failure('restore_backup', 'O backup de segurança precisa ser conferido antes de concluir a restauração.');
            }
            $this->drop(array_values($state['archive']));
        } else {
            $tables = (new MySqlStorage())->tables($this->pdo, '');
            if (in_array($state['archive'][$state['owner']], $tables, true)) {
                $this->rename($state['incoming'] + array_flip($state['archive']));
            }
            $this->drop(array_values($state['incoming']));
            if (isset($state['file_stage'])) {
                $this->restoreFiles($state);
            }
        }
        if (isset($state['file_stage'])) {
            ModuleRuntime::remove($state['file_stage']);
            ModuleRuntime::remove($state['file_archive']);
            if (isset($state['report'])) {
                ModuleRuntime::remove($this->currentFiles().'/releases');
            }
        }
        $this->app->db->exec('DELETE FROM pme_settings WHERE name=?', [$this->key]);
        return $state['report'] ?? null;
    }

    private function restoreFiles(array $state): void
    {
        foreach (self::SNAPSHOT_DIRS as $kind) {
            $target = $this->currentFiles().'/'.$kind;
            $archive = $state['file_archive'].'/'.$kind;
            if (is_dir($archive)) {
                ModuleRuntime::remove($target);
                $this->move($archive, $target);
            } elseif (!in_array($kind, $state['old_dirs'], true) && !is_dir($state['file_stage'].'/'.$kind)) {
                ModuleRuntime::remove($target);
            }
        }
    }

    private function currentFiles(): string
    {
        return $this->app->state('companies/'.$this->company['id']);
    }

    private function move(string $source, string $target): void
    {
        if (!rename($source, $target)) {
            throw new Failure('restore_files', 'Não foi possível concluir a troca dos arquivos do backup.');
        }
    }

    private function save(array $state): void
    {
        $this->app->db->exec('INSERT INTO pme_settings(name,value) VALUES(?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$this->key,$this->app->vault->seal($state)]);
    }

    private function location(): array
    {
        return $this->pdo->query('SELECT DATABASE() AS name,@@hostname AS host,@@port AS port')->fetch();
    }

    private function rename(array $tables): void
    {
        $pairs = [];
        foreach ($tables as $from => $to) {
            $pairs[] = self::identifier($from).' TO '.self::identifier($to);
        }
        $this->pdo->exec('RENAME TABLE '.implode(', ', $pairs));
    }

    private function drop(array $tables): void
    {
        $constraints = $this->pdo->query('SELECT TABLE_NAME,CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_TYPE=\'FOREIGN KEY\'')->fetchAll();
        foreach ($constraints as $constraint) {
            if (in_array($constraint['TABLE_NAME'], $tables, true)) {
                $this->pdo->exec('ALTER TABLE '.self::identifier($constraint['TABLE_NAME']).' DROP FOREIGN KEY `'.str_replace('`', '``', $constraint['CONSTRAINT_NAME']).'`');
            }
        }
        foreach ($tables as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS '.self::identifier($table));
        }
    }

    private static function identifier(string $name): string
    {
        return '`'.Id::identifier($name).'`';
    }
}
