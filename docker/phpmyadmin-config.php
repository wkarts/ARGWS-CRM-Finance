<?php
declare(strict_types=1);

// phpMyAdmin uses its own MySQL login and session alongside the CRM session.
$cfg['blowfish_secret'] = file_get_contents('/var/lib/argws-crm/config/phpmyadmin.key');
$cfg['AllowArbitraryServer'] = false;
$cfg['AllowThirdPartyFraming'] = false;
$cfg['DefaultLang'] = 'pt_BR';
$cfg['TempDir'] = sys_get_temp_dir().'/argws-phpmyadmin';
$servers = getenv('CRM_DATABASE_ADMIN_HOSTS') ?: getenv('ARGWS_DB_HOST') ?: 'database';
$index = 0;
foreach (array_unique(array_map('trim', explode(',', $servers))) as $server) {
    if (!preg_match('/^([a-zA-Z0-9_.-]+|\[[0-9a-fA-F:]+\])(?::([0-9]{1,5}))?$/D', $server, $parts)) { continue; }
    $port = isset($parts[2]) ? (int)$parts[2] : 3306;
    if ($port < 1 || $port > 65535) { continue; }
    $cfg['Servers'][++$index] = [
        'host'=>trim($parts[1],'[]'), 'port'=>(string)$port, 'verbose'=>$server,
        'auth_type'=>'cookie', 'AllowNoPassword'=>false,
    ];
}
