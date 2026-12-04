<?php
declare(strict_types=1);

// The isolated provisioning service uses the database container's private Unix socket.
if (PHP_SAPI !== 'cli') { exit(1); }
umask(0077);
require_once '/app/application/services/MonitorJournal.php';
use app\services\MonitorJournal;
function configureCompanyDatabases(): void
{
    $rootPassword = getenv('MYSQL_ROOT_PASSWORD');
    $database = (string) getenv('MYSQL_DATABASE');
    if (!$rootPassword || $database === '') { throw new RuntimeException('configuration'); }
    $pdo = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;charset=utf8mb4', 'root', $rootPassword, [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false, PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,
    ]);
    // MySQL partial revokes make schema patterns literal. Avoid creating a nonfunctional profile.
    if (stripos((string)$pdo->getAttribute(PDO::ATTR_SERVER_VERSION),'MariaDB') === false
        && (int)$pdo->query('SELECT @@GLOBAL.partial_revokes')->fetchColumn() !== 0) {
        throw new RuntimeException('partial_revokes');
    }
    $dir = '/bootstrap';
    $lock = fopen($dir.'/.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) { throw new RuntimeException('lock'); }
    $file = $dir.'/database.json';
    // Stage the generated account before changing MySQL, so a restart uses the same credentials.
    $pending = $dir.'/.pending';
    $source = is_file($file) ? $file : $pending;
    if (!is_file($source)) {
        $profile = ['username'=>'pme_admin_'.bin2hex(random_bytes(6)), 'password'=>bin2hex(random_bytes(32)),
            'namespace'=>'pme'.substr(hash('sha256', $database), 0, 12)];
        $tmp = tempnam($dir, '.new-');
        if ($tmp === false || file_put_contents($tmp, json_encode($profile, JSON_THROW_ON_ERROR)) === false || !rename($tmp,$pending)) {
            throw new RuntimeException('stage');
        }
    }
    $profile = json_decode(file_get_contents($source), true, 8, JSON_THROW_ON_ERROR);
    if (!preg_match('/\Apme_admin_[a-f0-9]{12}\z/', $profile['username'])
        || !preg_match('/\A[a-f0-9]{64}\z/', $profile['password'])
        || $profile['namespace'] !== 'pme'.substr(hash('sha256',$database),0,12)
        || str_starts_with(strtolower($database),$profile['namespace'])) { throw new RuntimeException('profile'); }
    $account = $pdo->quote($profile['username'])."@'%'";
    $q = $pdo->prepare("SELECT COUNT(*) FROM mysql.user WHERE User=? AND Host='%'");
    $q->execute([$profile['username']]);
    if (!(int)$q->fetchColumn()) {
        $pdo->exec('CREATE USER '.$account.' IDENTIFIED BY '.$pdo->quote($profile['password']));
    }
    // Authenticate the stored account before changing grants on a retry/restored volume.
    new PDO('mysql:host=database;charset=utf8mb4', $profile['username'], $profile['password'], [PDO::ATTR_TIMEOUT=>5]);
    $pdo->exec('GRANT CREATE USER ON *.* TO '.$account);
    $pdo->exec('GRANT ALL PRIVILEGES ON `'.$profile['namespace'].'%`.* TO '.$account.' WITH GRANT OPTION');
    if (!chgrp($source,33) || !chmod($source,0440) || !chgrp($dir,33) || !chmod($dir,0750)
        || ($source === $pending && !rename($pending,$file))) { throw new RuntimeException('permissions'); }
    echo "Conta de provisionamento dos bancos individuais pronta.\n";
}

function provisioningAccountReady(): bool
{
    $file = '/bootstrap/database.json';
    if (!is_readable($file)) { return false; }
    $profile = json_decode(file_get_contents($file), true, 8, JSON_THROW_ON_ERROR);
    $namespace = 'pme'.substr(hash('sha256', (string)getenv('MYSQL_DATABASE')), 0, 12);
    if (($profile['namespace'] ?? '') !== $namespace) { return false; }
    $db = new PDO('mysql:host=database;charset=utf8mb4', $profile['username'], $profile['password'], [
        PDO::ATTR_TIMEOUT=>4, PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    ]);
    $createUser = false;
    $schemaGrant = false;
    foreach ($db->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
        $createUser = $createUser || (str_contains($grant, 'CREATE USER') && str_contains($grant, ' ON *.* '));
        $schemaGrant = $schemaGrant || (str_contains($grant, ' ON `'.$namespace.'%`.* ') && str_contains($grant, 'WITH GRANT OPTION'));
    }
    return $createUser && $schemaGrant;
}

function checkProvisioningAccount(): bool
{
    try { return provisioningAccountReady(); } catch (Throwable) { return false; }
}

$mode = $argv[1] ?? '';
if ($mode === '--health') { exit(checkProvisioningAccount() ? 0 : 1); }
do {
    try {
        if ($mode !== '--monitor' || !checkProvisioningAccount()) { configureCompanyDatabases(); }
        MonitorJournal::record('provisionamento','ok','',0,'/bootstrap');
    } catch (Throwable $e) {
        MonitorJournal::record('provisionamento','falha',$e instanceof PDOException ? 'mysql' : 'preparacao',MonitorJournal::databaseCode($e),'/bootstrap');
        // PDO exception text can contain DSNs and account details.
        fwrite(STDERR, 'Falha ao preparar os bancos individuais ('.($e instanceof PDOException ? (string)$e->getCode() : get_class($e)).").\n");
        if ($mode !== '--monitor') { exit(1); }
    }
    if ($mode !== '--monitor') { break; }
    sleep(60);
} while (true);
