<?php

declare(strict_types=1);

namespace Multiempresa\Infrastructure;

use Multiempresa\Domain\{Failure,Id};

/** Import table dumps into a dedicated database or empty staging tables. */
final class ExternalSql
{
    public const MAX_UPLOAD = 64 * 1024 * 1024;
    private const MAX_SQL = 256 * 1024 * 1024;
    private const MAX_STATEMENT = 16 * 1024 * 1024;
    private const REQUIRED = ['migrations','options','staff','clients','contacts','invoices','modules','sessions'];

    private ?\ZipArchive $zip = null;
    private ?string $member = null;

    public function __construct(private string $path, string $extension)
    {
        $size = is_file($path) ? filesize($path) : false;
        if (!$size || $size > self::MAX_UPLOAD) {
            throw new Failure('external_size', 'Envie um backup .sql ou .zip de até 64 MiB.');
        }
        if ($extension === 'sql') {
            return;
        }
        if ($extension !== 'zip') {
            throw new Failure('external_format', 'Use um arquivo SQL ou um ZIP com um único arquivo SQL.');
        }
        if (!class_exists(\ZipArchive::class)) {
            throw new Failure('external_zip_support', 'Habilite a extensão ZIP do PHP ou envie o arquivo SQL extraído.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CHECKCONS | \ZipArchive::RDONLY) !== true) {
            throw new Failure('external_zip', 'O ZIP do backup não pôde ser aberto.');
        }
        $this->zip = $zip;
        $member = $zip->statIndex(0);
        if ($zip->numFiles !== 1 || !$member || !preg_match('/\.sql\z/i', $member['name']) || !$member['size'] || $member['size'] > self::MAX_SQL) {
            throw new Failure('external_zip', 'O ZIP deve conter um único SQL de até 256 MiB descompactado.');
        }
        $this->member = $member['name'];
    }

    /** Resolve a native Perfex table family before touching storage. */
    public function inspect(?string $sourcePrefix = null): array
    {
        $tables = [];
        foreach ($this->statements() as [$operation,$table]) {
            if ($operation !== 'CREATE') {
                continue;
            }
            if (isset($tables[strtolower($table)])) {
                throw new Failure('external_table', 'O SQL contém mais de uma definição da mesma tabela.');
            }
            $tables[strtolower($table)] = $table;
        }
        $candidates = [];
        foreach ($tables as $name => $table) {
            if (!str_ends_with($name, 'migrations')) {
                continue;
            }
            $prefix = substr($table, 0, -strlen('migrations'));
            $expected = array_map(static fn(string $name): string => strtolower($prefix.$name), self::REQUIRED);
            if (($sourcePrefix === null || $sourcePrefix === $prefix) && !array_diff($expected, array_keys($tables))) {
                $candidates[] = Id::prefix($prefix);
            }
        }
        if (count($candidates) !== 1) {
            throw new Failure('external_prefix', 'Não foi possível identificar uma única instalação Perfex completa no SQL. Confira o prefixo e exporte as tabelas centrais.');
        }
        $prefix = $candidates[0];
        $map = [];
        foreach ($tables as $name => $table) {
            if (!str_starts_with($name, strtolower($prefix))) {
                continue;
            }
            $suffix = strtolower(substr($table, strlen($prefix)));
            // The central registry and ownership markers belong to the destination installation.
            if (!self::internal($suffix)) {
                $map[$name] = Id::identifier(in_array($suffix, self::REQUIRED, true) ? $suffix : substr($table, strlen($prefix)));
            }
        }
        return ['prefix'=>$prefix,'tables'=>$map];
    }

    public function import(\PDO $pdo, array $plan, string $targetPrefix, bool $stage = false, ?\Closure $progress = null): array
    {
        Id::prefix($targetPrefix);
        $map = array_map(static fn(string $table): string => Id::identifier($targetPrefix.$table), $plan['tables']);
        $collations = array_fill_keys($pdo->query('SHOW COLLATION')->fetchAll(\PDO::FETCH_COLUMN), true);
        $conversions = [];
        $count = 0;
        $pdo->exec("SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO,STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION', SESSION time_zone='+00:00', SESSION foreign_key_checks=0");
        try {
            foreach ($this->statements() as [$operation,$table,$tail]) {
                $sourceTable = strtolower($table);
                $name = $map[$sourceTable] ?? null;
                if ($name === null) {
                    $prefix = strtolower($plan['prefix']);
                    if (str_starts_with($sourceTable, $prefix) && self::internal(substr($sourceTable, strlen($prefix)))) {
                        continue;
                    }
                    throw new Failure('external_table', 'Há tabelas fora da instalação Perfex selecionada.');
                }
                if ($operation === 'DROP' || ($operation === 'INSERT' && in_array(strtolower($plan['tables'][$sourceTable]), ['sessions','user_auto_login','user_autologin'], true))) {
                    continue;
                }
                $sql = match ($operation) {
                    'CREATE' => 'CREATE TABLE `'.$name.'` '.$this->definition($tail, $map, $collations, $conversions, true, $stage ? $name : ''),
                    'ALTER' => 'ALTER TABLE `'.$name.'` '.$this->definition($tail, $map, $collations, $conversions, false, $stage ? $name : ''),
                    'INSERT' => 'INSERT INTO `'.$name.'` '.$this->values($tail),
                };
                try {
                    $pdo->exec($sql);
                } catch (\PDOException $e) {
                    throw new Failure('external_sql', 'Falha ao importar a tabela '.$name.' (MySQL '.(int)($e->errorInfo[1] ?? 0).'). A base vinculada à empresa foi preservada.');
                }
                if ($operation === 'CREATE') {
                    ++$count;
                    if ($count % 5 === 0 || $count === count($map)) {
                        $progress?->__invoke('import', "Tabelas criadas: $count de ".count($map).'.');
                    }
                }
            }
        } finally {
            $pdo->exec('SET SESSION foreign_key_checks=1');
        }
        SqlScript::verifyForeignKeys($pdo, $targetPrefix);
        return ['tables'=>$count, 'conversions'=>$conversions];
    }

    private static function internal(string $table): bool
    {
        return $table === 'multiempresa' || str_starts_with($table, 'pme_') || str_starts_with($table, 'multiempresa_');
    }

    private function statements(): \Generator
    {
        $stream = $this->zip ? $this->zip->getStream($this->member) : fopen($this->path, 'rb');
        if (!$stream) {
            throw new Failure('external_open', 'Não foi possível ler o SQL do backup.');
        }
        $identifier = '(?:`([A-Za-z][A-Za-z0-9_]{0,63})`|([A-Za-z][A-Za-z0-9_]{0,63}))';
        $declaredDatabase = null;
        try {
            foreach (SqlScript::streamStatements($stream, self::MAX_STATEMENT, self::MAX_SQL) as $sql) {
                $sql = preg_replace('/\A\xEF\xBB\xBF/', '', $sql, 1);
                if (preg_match('/\A(?:USE\s+|CREATE\s+DATABASE\s+(?:IF\s+NOT\s+EXISTS\s+)?)(`[A-Za-z0-9_-]{1,64}`|[A-Za-z0-9_]{1,64})(?=\s|$)/i', $sql, $database)) {
                    $name = trim($database[1], '`');
                    if ($declaredDatabase !== null && $declaredDatabase !== $name) {
                        throw new Failure('external_database', 'Envie o SQL de um único banco Perfex.');
                    }
                    $declaredDatabase = $name;
                    continue;
                }
                if (preg_match('/\A(?:SET\s+(?:SQL_MODE|TIME_ZONE|NAMES|CHARACTER_SET_CLIENT|FOREIGN_KEY_CHECKS|UNIQUE_CHECKS|SQL_NOTES|@(?:OLD_)?[A-Z_]+)\b|(?:START TRANSACTION|COMMIT|UNLOCK TABLES)\s*\z|LOCK TABLES\s)/i', $sql)) {
                    // The importer controls transaction settings. Dump prologues never run.
                    continue;
                }
                if (preg_match('/\A(CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|ALTER\s+TABLE|INSERT\s+INTO|DROP\s+TABLE\s+IF\s+EXISTS)\s+'.$identifier.'(?![A-Z0-9_\x60])\s*(.*)\z/is', $sql, $m)) {
                    $operation = strtoupper(strtok($m[1], " \t\n\r"));
                    if ($operation !== 'DROP' || $m[4] === '') {
                        yield [$operation,$m[2] !== '' ? $m[2] : $m[3],$m[4]];
                        continue;
                    }
                }
                throw new Failure('external_statement', 'O SQL deve conter apenas tabelas e dados Perfex de um único banco, sem procedimentos, views ou comandos de servidor.');
            }
        } finally {
            fclose($stream);
        }
    }

    private function values(string $tail): string
    {
        $columns = '(?:\(\s*(?:`[A-Za-z0-9_]+`|[A-Za-z_][A-Za-z0-9_]*)(?:\s*,\s*(?:`[A-Za-z0-9_]+`|[A-Za-z_][A-Za-z0-9_]*))*\s*\)\s*)?';
        if (!preg_match('/\A'.$columns.'VALUES\s*(?=\()/i', $tail, $m)) {
            throw new Failure('external_values', 'Os INSERTs devem usar VALUES com os dados exportados.');
        }
        $offset = strlen($m[0]);
        $length = strlen($tail);
        $literal = "~\\G\\s*(?:'(?:(?:[^'\\\\]++)|\\\\.|'')*+'|\"(?:(?:[^\"\\\\]++)|\\\\.|\"\")*+\"|NULL\\b|0x[0-9a-f]+|[bBxX]'[0-9a-f]+'|[+-]?(?:[0-9]+(?:\\.[0-9]*)?|\\.[0-9]+)(?:e[+-]?[0-9]+)?)\\s*~is";
        while (preg_match('/\G\s*\(/', $tail, $open, 0, $offset)) {
            $offset += strlen($open[0]);
            do {
                if (!preg_match($literal, $tail, $value, 0, $offset)) {
                    break 2;
                }
                $offset += strlen($value[0]);
                $separator = $tail[$offset++] ?? '';
            } while ($separator === ',');
            if ($separator !== ')') {
                break;
            }
            if ($offset === $length) {
                return $tail;
            }
            if (!preg_match('/\G\s*,/', $tail, $comma, 0, $offset)) {
                break;
            }
            $offset += strlen($comma[0]);
        }
        throw new Failure('external_values', 'O SQL contém uma expressão não suportada em um valor exportado.');
    }

    private function definition(string $tail, array $tables, array $collations, array &$conversions, bool $create, string $stageTable): string
    {
        // Mask literals and column identifiers when checking DDL, preserving them byte for byte.
        $quoted = '~\x27(?:[^\x27\\\\]++|\\\\.|\x27\x27)*+\x27|"(?:[^"\\\\]++|\\\\.|"")*+"|`[^`]*+`~s';
        $masked = preg_replace_callback($quoted, static fn(array $m): string => str_repeat(' ', strlen($m[0])), $tail);
        if ($masked === null || preg_match('/[\x27"`@;]|\b(?:SELECT|LIKE|UNION|TABLESPACE|PARTITION|DIRECTORY|DISCARD|IMPORT|RENAME|EXCHANGE|PROCEDURE|TRIGGER|CONNECTION|GENERATED|SECONDARY_LOAD|SECONDARY_ENGINE|OUTFILE|INFILE|ENCRYPTION|AS)\b/i', $masked)
            || preg_match('/(?<![0-9])\.(?![0-9])/', $masked)
            || ($create ? !str_starts_with($tail,'(') : !preg_match('/\A(?:ADD|MODIFY|AUTO_INCREMENT|DISABLE\s+KEYS|ENABLE\s+KEYS)\b/i', $masked))) {
            throw new Failure('external_definition', 'Há uma definição de tabela incompatível com a importação isolada.');
        }
        if (preg_match_all('/\bENGINE\s*=?\s*(\w*)/i', $masked, $engines)) {
            foreach ($engines[1] as $engine) {
                if (strtoupper($engine) !== 'INNODB') {
                    throw new Failure('external_engine', 'O SQL contém tabelas que não usam InnoDB.');
                }
            }
        }
        // Rewrite only known FK destinations and unsupported MySQL 8 collations.
        $pattern = '~\b(REFERENCES)\s+(`[A-Za-z0-9_]+`|[A-Za-z][A-Za-z0-9_]*)|\b(COLLATE)(\s*=?\s*)(\w+)|\b(CONSTRAINT)\s+(`[^`]+`|\w+)(?=\s+(?:FOREIGN|CHECK|UNIQUE)\b)|'.substr($quoted, 1, -2).'~is';
        return preg_replace_callback($pattern, static function (array $m) use ($tables,$collations,&$conversions,$stageTable): string {
            if (!empty($m[1])) {
                $name = $tables[strtolower(trim($m[2], '`'))] ?? null;
                if ($name === null) {
                    throw new Failure('external_reference', 'Uma chave estrangeira aponta para fora das tabelas importadas.');
                }
                return $m[1].' `'.$name.'`';
            }
            if (!empty($m[3]) && !isset($collations[$m[5]]) && strtolower($m[5]) === 'utf8mb4_0900_ai_ci') {
                $conversions[$m[5]] = 'utf8mb4_unicode_ci';
                return $m[3].$m[4].'utf8mb4_unicode_ci';
            }
            if ($stageTable !== '' && !empty($m[6])) {
                return 'CONSTRAINT `pme_'.substr(hash('sha256', $stageTable.':'.$m[7]), 0, 40).'`';
            }
            return $m[0];
        }, $tail) ?? throw new Failure('external_definition', 'Não foi possível preparar a estrutura de uma tabela.');
    }
}
