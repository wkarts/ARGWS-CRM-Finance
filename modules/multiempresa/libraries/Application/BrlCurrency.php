<?php
declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\{Failure, Id};
use PDO;

final class BrlCurrency
{
    public static function seed(): array
    {
        return [
            'id' => '1', 'symbol' => 'R$', 'name' => 'BRL', 'decimal_separator' => ',',
            'thousand_separator' => '.', 'placement' => 'before', 'isdefault' => '1',
        ];
    }

    public static function normalize(PDO $pdo, string $prefix, bool $apply, ?string $expected = null): array
    {
        $name = Id::identifier($prefix.'currencies');
        $table = '`'.$name.'`';
        $rows = $pdo->query('SELECT * FROM '.$table.' ORDER BY id'.($apply ? ' FOR UPDATE' : ''))->fetchAll(PDO::FETCH_ASSOC);
        $brl = array_values(array_filter($rows, static fn($row) => strtoupper(trim($row['name'])) === 'BRL'));
        $defaults = array_values(array_filter($rows, static fn($row) => (int)$row['isdefault'] === 1));
        if (count($brl) > 1 || count($defaults) > 1) {
            throw new Failure('currency_duplicate', 'Há mais de um cadastro BRL ou mais de uma moeda padrão. Confira o cadastro de moedas.');
        }

        $default = $defaults[0] ?? null;
        $canonical = $brl[0] ?? $default;
        $remove = [];
        $preserved = [];
        $references = null;
        foreach ($rows as $row) {
            if (strtoupper(trim($row['name'])) === 'BRL') {
                continue;
            }
            $foreignDefault = $default && $row['id'] === $default['id'];
            $seeded = in_array(strtoupper(trim($row['name'])), ['USD', 'EUR'], true);
            if (!$foreignDefault && !$seeded) {
                continue;
            }

            $references ??= self::referenceColumns($pdo, $prefix, $name);
            if (self::isReferenced($pdo, $references, $row, $apply)) {
                if ($foreignDefault) {
                    throw new Failure('currency_in_use', 'A moeda padrão atual tem registros vinculados. Confira o histórico antes de alterar a configuração desta empresa.');
                }
                $preserved[] = strtoupper(trim($row['name']));
            } elseif ($seeded && (!$canonical || $row['id'] !== $canonical['id'])) {
                $remove[] = $row['id'];
            }
        }

        $format = self::seed();
        unset($format['id']);
        $isCurrent = $canonical && !$remove;
        foreach ($format as $field => $value) {
            $isCurrent = $isCurrent && (string)$canonical[$field] === $value;
        }
        $detail = $isCurrent ? 'A moeda padrão já é BRL (R$).' : 'Definir BRL (R$) como moeda padrão.';
        if ($remove) {
            $detail .= ' Remover '.count($remove).' cadastro(s) USD/EUR sem uso identificado.';
        }
        if ($preserved) {
            $detail .= ' Preservar moedas vinculadas ao histórico: '.implode(', ', array_unique($preserved)).'.';
        }
        $checksum = hash('sha256', json_encode([$rows,$remove,$preserved], JSON_THROW_ON_ERROR));
        $result = ['detail'=>$detail, 'checksum'=>$checksum];
        if ($apply && !$isCurrent && $expected !== null && !hash_equals($expected, $checksum)) {
            throw new Failure('currency_changed', 'A configuração ou o uso das moedas mudou. Gere uma nova prévia.');
        }
        if (!$apply || $isCurrent) {
            return $result;
        }

        $pdo->exec('UPDATE '.$table.' SET isdefault=0 WHERE isdefault=1');
        if ($canonical) {
            $q = $pdo->prepare('UPDATE '.$table.' SET symbol=?, name=?, decimal_separator=?, thousand_separator=?, placement=?, isdefault=? WHERE id=?');
            $q->execute([...array_values($format), $canonical['id']]);
        } else {
            $q = $pdo->prepare('INSERT INTO '.$table.' (symbol,name,decimal_separator,thousand_separator,placement,isdefault) VALUES(?,?,?,?,?,?)');
            $q->execute(array_values($format));
        }
        foreach ($remove as $id) {
            $q = $pdo->prepare('DELETE FROM '.$table.' WHERE id=?');
            $q->execute([$id]);
        }
        return $result;
    }

    private static function referenceColumns(PDO $pdo, string $prefix, string $currencies): array
    {
        $q = $pdo->prepare("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND LEFT(TABLE_NAME,?)=? AND TABLE_NAME<>?
            AND TABLE_NAME IN (SELECT TABLE_NAME FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE')
            AND (COLUMN_NAME REGEXP '(^|_)currenc(y|ies)(_|$)' OR
                (TABLE_NAME,COLUMN_NAME) IN (
                    SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
                    WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE()
                    AND REFERENCED_TABLE_NAME=? AND REFERENCED_COLUMN_NAME='id'
                ))");
        $q->execute([strlen($prefix), $prefix, $currencies, $currencies]);
        return $q->fetchAll(PDO::FETCH_NUM);
    }

    private static function isReferenced(PDO $pdo, array $references, array $currency, bool $apply): bool
    {
        $locking = $apply ? ' FOR UPDATE' : '';
        foreach ($references as [$table, $column, $type]) {
            $column = '`'.Id::identifier($column).'`';
            $table = '`'.Id::identifier($table).'`';
            if (in_array($type, ['char','varchar','tinytext','text','mediumtext','longtext','enum','set'], true)) {
                $q = $pdo->prepare('SELECT 1 FROM '.$table.' WHERE '.$column.' IN (?,?) LIMIT 1'.$locking);
                $q->execute([(string)$currency['id'], $currency['name']]);
            } elseif (in_array($type, ['int','tinyint','smallint','mediumint','bigint','decimal'], true)) {
                $q = $pdo->prepare('SELECT 1 FROM '.$table.' WHERE '.$column.'=? LIMIT 1'.$locking);
                $q->execute([(int)$currency['id']]);
            } else {
                // A custom field with an unknown representation can hold a reference.
                $q = $pdo->query('SELECT 1 FROM '.$table.' WHERE '.$column.' IS NOT NULL LIMIT 1'.$locking);
            }
            if ($q->fetchColumn()) {
                return true;
            }
        }
        return false;
    }
}
