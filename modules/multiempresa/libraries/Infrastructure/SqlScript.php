<?php

declare(strict_types=1);

namespace Multiempresa\Infrastructure;

use Multiempresa\Domain\{Failure,Id};

/** SQL lexer: delimiters and identifiers are never rewritten inside string literals. */
final class SqlScript
{
    public static function statements(string $sql): array
    {
        $out = [];
        $buffer = '';
        $quote = null;
        $n = strlen($sql);
        for ($i = 0;
            $i < $n;
            $i++) {
            $c = $sql[$i];
            $next = $sql[$i + 1] ?? '';
            if ($quote !== null) {
                $buffer .= $c;
                if ($c === '\\' && $quote !== '`' && $i + 1 < $n) {
                    $buffer .= $sql[++$i];
                } elseif ($c === $quote) {
                    if ($next === $quote) {
                        $buffer .= $sql[++$i];
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }
            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
                $buffer .= $c;
                continue;
            }
            if (($c === '-' && $next === '-' && preg_match('/\s/', $sql[$i + 2] ?? ' ')) || $c === '#') {
                while ($i < $n && $sql[$i] !== "\n") {
                    $i++;
                }
                $buffer .= "\n";
                continue;
            }
            if ($c === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    throw new Failure('sql_comment', 'Comentário SQL incompleto.');
                }
                $i = $end + 1;
                $buffer .= ' ';
                continue;
            }
            if ($c === ';') {
                if (trim($buffer) !== '') {
                    $out[] = trim($buffer);
                }
                $buffer = '';
            } else {
                $buffer .= $c;
            }
        }
        if ($quote !== null) {
            throw new Failure('sql_string', 'String SQL incompleta.');
        }
        if (trim($buffer) !== '') {
            $out[] = trim($buffer);
        }
        return $out;
    }
    public static function rewrite(string $sql, string $from, string $to, array $tables = []): string
    {
        Id::prefix($from);
        Id::prefix($to);
        if ($from === $to) { return $sql; }
        if ($tables) {
            $map = [];
            foreach ($tables as $table) {
                $map[Id::identifier($from.$table)] = Id::identifier($to.$table);
            }
            return \Multiempresa\Perfex\ModuleRuntime::rewrite($sql, $map, false, $from === '' ? null : [$from,$to]);
        }
        if ($from === '') {
            throw new Failure('sql_table_map', 'Informe as tabelas do snapshot sem prefixo.');
        }
        return preg_replace_callback('/\x27(?:\\\\.|\x27\x27|[^\x27\\\\])*\x27|"(?:\\\\.|""|[^"\\\\])*"|`([^`]+)`/s', static function ($m) use ($from, $to) {
            if (isset($m[1]) && str_starts_with($m[1], $from)) {
                return '`'.$to.substr($m[1], strlen($from)).'`';
            }
            return $m[0];
        }, $sql) ?? throw new Failure('sql_rewrite', 'Falha ao preparar SQL.');
    }
    public static function import(\PDO $pdo, string $script, string $from, string $to, array $tables = [], bool $staged = false): void
    {
        foreach (self::statements($script) as $s) {
            if (preg_match('/\A(?:SET\s|START TRANSACTION|COMMIT)/i', $s)) {
                continue;
            }
            if (!preg_match('/\A(?:CREATE TABLE|ALTER TABLE|INSERT INTO)\s+`'.preg_quote($from, '/').'[a-zA-Z0-9_]+`/i', $s)) {
                throw new Failure('sql_unsupported', 'O esquema contém instrução não suportada.');
            }
            $sql = self::rewrite($s, $from, $to, $tables);
            if ($staged && preg_match('/\A(?:CREATE|ALTER) TABLE\s+`([a-zA-Z0-9_]+)`/i', $sql, $table)) {
                $sql = preg_replace_callback(
                    '~\bCONSTRAINT\s+(`[^`]+`|\w+)(?=\s+(?:FOREIGN|CHECK|UNIQUE)\b)|\x27(?:[^\x27\\\\]++|\\\\.|\x27\x27)*+\x27|"(?:(?:[^"\\\\]++)|\\\\.|"")*+"|`[^`]*+`~is',
                    static fn(array $match): string => isset($match[1]) ? 'CONSTRAINT `pme_'.substr(hash('sha256', $table[1].':'.$match[1]), 0, 40).'`' : $match[0],
                    $sql
                ) ?? throw new Failure('sql_rewrite', 'Falha ao preparar as restrições do backup.');
            }
            $pdo->exec($sql);
        }
    }
    /** Read generated snapshots with memory bounded by the largest SQL statement. */
    public static function importStream(\PDO $pdo, $stream, string $from, string $to, array $tables = [], bool $staged = false, ?\Closure $progress = null): void
    {
        $processed = 0;
        $reported = microtime(true);
        foreach (self::streamStatements($stream) as $statement) {
            self::import($pdo, $statement.';', $from, $to, $tables, $staged);
            ++$processed;
            if ($progress && $processed % 100 === 0 && microtime(true) - $reported > 0.8) {
                $progress('import', $processed.' instruções do backup processadas.');
                $reported = microtime(true);
            }
        }
    }
    public static function verifyForeignKeys(\PDO $pdo, string $prefix): void
    {
        $database = $pdo->query('SELECT DATABASE()')->fetchColumn();
        $keys = $pdo->query('SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME,REFERENCED_TABLE_SCHEMA FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY ORDINAL_POSITION');
        $groups = [];
        foreach ($keys->fetchAll(\PDO::FETCH_ASSOC) as $key) {
            if (str_starts_with($key['TABLE_NAME'], $prefix)) {
                $groups[$key['TABLE_NAME']][$key['CONSTRAINT_NAME']][] = $key;
            }
        }
        $identifier = static fn(string $name): string => '`'.str_replace('`', '``', $name).'`';
        foreach ($groups as $constraints) {
            foreach ($constraints as $columns) {
                $key = $columns[0];
                if ($key['REFERENCED_TABLE_SCHEMA'] !== $database || !str_starts_with($key['REFERENCED_TABLE_NAME'], $prefix)) {
                    throw new Failure('restore_foreign_scope', 'Chave estrangeira aponta para fora da empresa.');
                }
                $joins = [];
                $nonnull = [];
                foreach ($columns as $column) {
                    $joins[] = 'c.'.$identifier($column['COLUMN_NAME']).'=p.'.$identifier($column['REFERENCED_COLUMN_NAME']);
                    $nonnull[] = 'c.'.$identifier($column['COLUMN_NAME']).' IS NOT NULL';
                }
                $check = 'SELECT 1 FROM '.$identifier($key['TABLE_NAME']).' c LEFT JOIN '.$identifier($key['REFERENCED_TABLE_NAME']).' p ON '.implode(' AND ', $joins).' WHERE '.implode(' AND ', $nonnull).' AND p.'.$identifier($key['REFERENCED_COLUMN_NAME']).' IS NULL LIMIT 1';
                if ($pdo->query($check)->fetchColumn() !== false) {
                    throw new Failure('restore_foreign_key', 'Integridade referencial não confirmada na tabela '.$key['TABLE_NAME'].'.');
                }
            }
        }
    }

    public static function streamStatements($stream, int $maxStatement = 0, int $maxBytes = 0): \Generator
    {
        $buffer = '';
        $quote = null;
        $comment = false;
        $read = 0;
        while (($line = ($maxStatement ? fgets($stream, $maxStatement + 2) : fgets($stream))) !== false) {
            $n = strlen($line);
            $read += $n;
            if (($maxStatement && $n > $maxStatement) || ($maxBytes && $read > $maxBytes)) {
                throw new Failure('sql_size', 'O SQL excede o limite de tamanho aceito.');
            }
            for ($i = 0;
                $i < $n;
                $i++) {
                $c = $line[$i];
                $next = $line[$i + 1] ?? '';
                if ($comment) {
                    if ($c === '*' && $next === '/') {
                        $comment = false;
                        $i++;
                        $buffer .= ' ';
                    }
                    continue;
                }
                if ($quote !== null) {
                    $buffer .= $c;
                    if ($c === '\\' && $quote !== '`' && $i + 1 < $n) {
                        $buffer .= $line[++$i];
                    } elseif ($c === $quote) {
                        if ($next === $quote) {
                            $buffer .= $line[++$i];
                        } else {
                            $quote = null;
                        }
                    }
                    continue;
                }
                if ($c === "'" || $c === '"' || $c === '`') {
                    $quote = $c;
                    $buffer .= $c;
                } elseif ($c === '#' || ($c === '-' && $next === '-' && preg_match('/\s/', $line[$i + 2] ?? ' '))) {
                    $buffer .= "\n";
                    break;
                } elseif ($c === '/' && $next === '*') {
                    $comment = true;
                    $i++;
                } elseif ($c === ';') {
                    if ($maxStatement && strlen($buffer) > $maxStatement) {
                        throw new Failure('sql_size', 'O SQL contém uma instrução acima do limite de tamanho aceito.');
                    }
                    if (trim($buffer) !== '') {
                        yield trim($buffer);
                    }
                    $buffer = '';
                } else {
                    $buffer .= $c;
                }
            }
            if ($maxStatement && strlen($buffer) > $maxStatement) {
                throw new Failure('sql_size', 'O SQL contém uma instrução acima do limite de tamanho aceito.');
            }
        }
        if ($quote !== null || $comment || !feof($stream)) {
            throw new Failure('sql_stream', 'Snapshot SQL incompleto.');
        }
        if (trim($buffer) !== '') {
            yield trim($buffer);
        }
    }
}
