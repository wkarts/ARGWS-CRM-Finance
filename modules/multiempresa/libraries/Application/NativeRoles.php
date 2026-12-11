<?php
declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\Failure;
use PDO;

final class NativeRoles
{
    public static function permissions(?string $stored): array
    {
        if ($stored === null || $stored === '') {
            return [];
        }
        $decoded = json_decode($stored, true, 12);
        if (!is_array($decoded) && str_starts_with($stored, 'a:')) {
            $decoded = @unserialize($stored, ['allowed_classes' => false, 'max_depth' => 12]);
        }
        if (!is_array($decoded)) {
            throw new Failure('role_permissions', 'A função tem permissões em um formato incompatível.');
        }

        $permissions = [];
        foreach ($decoded as $feature => $capabilities) {
            if (!is_string($feature) || !self::validKey($feature) || !is_array($capabilities)) {
                throw new Failure('role_permissions', 'A função tem permissões em um formato incompatível.');
            }
            foreach ($capabilities as $key => $value) {
                $capability = is_int($key) ? $value : $key;
                if (!is_string($capability) || !self::validKey($capability)) {
                    throw new Failure('role_permissions', 'A função tem permissões em um formato incompatível.');
                }
                if (is_int($key) || $value) {
                    $permissions[$feature][$capability] = $capability;
                }
            }
        }

        foreach ($permissions as &$values) {
            sort($values, SORT_STRING);
        }
        unset($values);
        ksort($permissions, SORT_STRING);
        return $permissions;
    }

    private static function validKey(string $key): bool
    {
        return (bool)preg_match('/\A[a-zA-Z0-9_.:-]{1,60}\z/', $key);
    }

    public static function copy(PDO $pdo, string $prefix, array $source, bool $apply): ?int
    {
        $table = '`'.$prefix.'roles`';
        $q = $pdo->prepare('SELECT roleid,permissions FROM '.$table.' WHERE name=?'.($apply ? ' FOR UPDATE' : ''));
        $q->execute([$source['name']]);
        $matches = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($matches) > 1 || ($matches && self::permissions($matches[0]['permissions']) !== self::permissions($source['permissions']))) {
            throw new Failure('role_conflict', 'Já existe uma função com este nome e permissões diferentes ou duplicadas.');
        }
        if ($matches) {
            return (int)$matches[0]['roleid'];
        }
        if (!$apply) {
            return null;
        }
        $q = $pdo->prepare('INSERT INTO '.$table.' (name,permissions) VALUES(?,?)');
        $q->execute([$source['name'], $source['permissions']]);
        return (int)$pdo->lastInsertId();
    }

    public static function assign(PDO $pdo, string $prefix, int $staff, int $role, array $permissions): void
    {
        $q = $pdo->prepare('UPDATE `'.$prefix.'staff` SET role=? WHERE staffid=?');
        $q->execute([$role, $staff]);
        $q = $pdo->prepare('DELETE FROM `'.$prefix.'staff_permissions` WHERE staff_id=?');
        $q->execute([$staff]);
        self::writePermissions($pdo, $prefix, $staff, $permissions);
    }

    private static function writePermissions(PDO $pdo, string $prefix, int $staff, array $permissions): void
    {
        $q = $pdo->prepare('INSERT INTO `'.$prefix.'staff_permissions` (staff_id,feature,capability) VALUES(?,?,?)');
        foreach ($permissions as $feature => $capabilities) {
            foreach ($capabilities as $capability) {
                $q->execute([$staff, $feature, $capability]);
            }
        }
    }
}
