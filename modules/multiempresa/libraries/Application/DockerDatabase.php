<?php
declare(strict_types=1);
namespace Multiempresa\Application;

use Multiempresa\Domain\Failure;

final class DockerDatabase
{
    /** Root credentials never enter this runtime. */
    public static function profile(): ?array
    {
        $file = getenv('ARGWS_COMPANY_DB_PROFILE');
        $host = getenv('ARGWS_DB_HOST');
        if (($host && $host !== 'database') || !$file || !is_file($file)) { return null; }
        $record = json_decode((string)file_get_contents($file), true, 8);
        if (!is_array($record) || !preg_match('/\Apme_admin_[a-f0-9]{12}\z/', (string)($record['username'] ?? ''))
            || !preg_match('/\A[a-f0-9]{64}\z/', (string)($record['password'] ?? ''))
            || !preg_match('/\Apme[a-f0-9]{12}\z/', (string)($record['namespace'] ?? ''))) {
            throw new Failure('docker_db_profile','O perfil de provisionamento Docker está incompleto. Confira o serviço de bancos da stack.');
        }
        return ['operation'=>'automatic', 'isolation'=>'database', 'host'=>'database','port'=>3306,
            'username'=>$record['username'],'password'=>$record['password'],'user_host'=>'%',
            'database_pattern'=>$record['namespace'].'_{org}_{company}', 'shared_database'=>''];
    }

    public static function inherit(array $saved): bool
    {
        $defaults = GlobalSettings::defaults()['database'];
        $managed = $saved['use_stack'] ?? null;
        if (!empty($saved['manual_override'])) { return false; }
        unset($saved['use_stack'], $saved['manual_override']);
        if ($managed === true) { return true; }
        // Older forms saved "automatic" with loopback and no account before a stack profile existed.
        if (($saved['operation'] ?? '') === 'automatic' && !array_diff_assoc($saved, ['operation'=>'automatic'] + $defaults)) {
            return true;
        }
        return !array_diff_assoc($saved, $defaults);
    }
}
