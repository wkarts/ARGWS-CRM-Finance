<?php
declare(strict_types=1);

// Run only against a disposable local MariaDB, using the existing four-mode fixture.
require __DIR__ . '/../modules/nfse_nacional/tests/database_matrix_test.php';
define('APP_MODULES_PATH', dirname(__DIR__) . '/modules/');
require __DIR__ . '/../application/libraries/App_module_migration.php';
$ci = &get_instance();
$ci->load = new class { public function dbforge() {} };
$ci->lang = new class {
    public function load($name) {}
    public function line($name) { return $name; }
};
$ci->app_modules = new class {
    public function get($name) { return ['headers' => ['version' => NFSE_NACIONAL_VERSION]]; }
};
$modules = $prefix . 'modules';
$renders = ($prefix . 'nfse_nacional_package_renders');
$db->pdo->exec("CREATE TABLE `$modules` (module_name VARCHAR(100) PRIMARY KEY, installed_version VARCHAR(10) NOT NULL)");
verify($db->insert($modules, ['module_name' => 'nfse_nacional', 'installed_version' => '1.4.1']), 'seed installed version');
$db->pdo->exec("DROP TABLE `$renders`");
$now = gmdate('Y-m-d H:i:s');
$xml = '<original>synthetic fiscal archive preserved byte for byte</original>';
verify($db->insert(($prefix . 'nfse_nacional_national_documents'), [
    'issuer_tax_id' => '11222333000181', 'environment' => '2', 'direction' => 'issued',
    'access_key' => str_repeat('1', 50), 'nfse_number' => '142', 'dps_id' => 'fixture',
    'provider_name' => 'Fixture', 'provider_tax_id' => '11222333000181',
    'recipient_name' => 'Fixture recipient', 'recipient_tax_id' => '52998224725',
    'service_amount' => '100.00', 'issued_at' => $now, 'competence' => '2026-11-10',
    'status' => 'authorized', 'nsu' => '24400', 'xml_enc' => $model->crypto()->encrypt($xml),
    'xml_hash' => hash('sha256', $xml), 'fiscal_meta_json' => '{}',
    'synced_at' => $now, 'created_at' => $now, 'updated_at' => $now,
]), 'seed existing encrypted fiscal archive');
verify($db->insert(($prefix . 'nfse_nacional_national_sync'), [
    'issuer_tax_id' => '11222333000181', 'environment' => '2', 'last_nsu' => '24400', 'updated_at' => $now,
]), 'seed confirmed NSU');
$jobId = str_repeat('a', 32);
verify($db->insert(($prefix . 'nfse_nacional_package_jobs'), [
    'id' => $jobId, 'scope' => nfse_nacional_scope(), 'issuer_tax_id' => '11222333000181', 'staff_id' => 7,
    'filters_json' => '{}', 'status' => 'building', 'national_ceiling' => 1, 'local_ceiling' => 0,
    'document_count' => 1, 'created_at' => $now, 'updated_at' => $now, 'expires_at' => $now,
]), 'seed unfinished preparation from 1.4.1');
$snapshot = static function () use ($db, $modules): array {
    $rows = [];
    foreach ($db->query('SHOW TABLES')->result_array() as $table) {
        $table = array_values($table)[0];
        if ($table === $modules || str_ends_with($table, 'package_renders')) { continue; }
        $rows[$table] = $db->query("SELECT * FROM `$table`")->result_array();
    }
    return $rows;
};
$original = $snapshot();
$marker = static fn() => $db->where('module_name', 'nfse_nacional')->get($modules)->row_array()['installed_version'];
$runner = new App_module_migration('nfse_nacional');
$db->failOn = 'CREATE TABLE IF NOT EXISTS `' . $renders . '`';
$failed = false;
try { $runner->version(142); } catch (RuntimeException $error) { $failed = true; }
verify($failed && !$db->table_exists($renders) && $marker() === '1.4.1', 'failed DDL keeps old installed marker');
verify($snapshot() === $original, 'failed migration preserves archive, settings, credentials, NSU and queued work');
verify((string) $runner->version(142) === '142' && $marker() === '1.4.2', 'real native runner persists successful upgrade');
verify($db->table_exists($renders) && $snapshot() === $original, 'upgrade only adds the temporary renders table');
verify($runner->version(142) === true, 'already-current native runner is a no-op');

$pdf = '%PDF-1.4 synthetic encrypted chunk';
$chunk = ['job_id' => $jobId, 'item_id' => 1, 'chunk_number' => 1, 'payload_enc' => $model->crypto()->encrypt($pdf)];
verify($db->insert($renders, $chunk), 'render chunk is persisted in real SQL');
verify(!$db->insert($renders, $chunk), 'SQL uniqueness rejects duplicate render chunks');
verify($model->crypto()->decrypt($db->get($renders)->row_array()['payload_enc']) === $pdf, 'render is readable with unchanged company encryption');
(new Migration_Version_142())->up();
verify($db->count_all_results($renders) === 1 && $snapshot() === $original, 'migration replay preserves render and existing data');
require __DIR__ . '/../modules/nfse_nacional/install.php';
verify($db->count_all_results($renders) === 1 && $snapshot() === $original, 'reactivation preserves temporary work and fiscal archive');

// The legacy runner does not propagate failed marker writes. Verify the stored
// marker independently, then retry safely without claiming the first run succeeded.
verify($db->where('module_name', 'nfse_nacional')->update($modules, ['installed_version' => '1.4.1']), 'reset only disposable migration marker');
$db->failOn = 'UPDATE `' . $modules . '`';
$runner->version(142);
verify($marker() === '1.4.1', 'failed tracking is detectable in persisted marker despite runner return');
$runner->version(142);
verify($marker() === '1.4.2' && $db->count_all_results($renders) === 1 && $snapshot() === $original, 'retry after marker failure is idempotent and preserves data');
verify(!$other->table_exists($renders), 'migration never changes another company database');
// Capture every business table, including temporary PDF chunks, and its schema.
// Version 143 must only advance the installed marker, even after a failed write.
$completeSnapshot = static function () use ($db, $modules): array {
    $state = [];
    foreach ($db->query('SHOW TABLES')->result_array() as $table) {
        $table = array_values($table)[0];
        if ($table === $modules) { continue; }
        $state[$table] = [
            'schema' => $db->query("SHOW CREATE TABLE `$table`")->row_array(),
            'rows' => $db->query("SELECT * FROM `$table`")->result_array(),
        ];
    }
    return $state;
};
$before143 = $completeSnapshot();
$db->failOn = 'UPDATE `' . $modules . '`';
$runner->version(143);
verify($marker() === '1.4.2' && $completeSnapshot() === $before143, 'failed 143 marker write leaves all data and schema unchanged');
verify((string) $runner->version(143) === '143' && $marker() === '1.4.3', 'native runner persists version 143 after retry');
verify($completeSnapshot() === $before143, '143 changes no business data or schema, including pending jobs and encrypted renders');
verify($runner->version(143) === true && $marker() === '1.4.3', '143 upgrade is idempotent');
(new Migration_Version_143())->up();
require __DIR__ . '/../modules/nfse_nacional/install.php';
verify($completeSnapshot() === $before143, '143 replay and reactivation preserve all data and schema');
verify(!$other->table_exists($renders), '143 does not touch another company database');
// The 144 parser compatibility update is also a version-only migration.
$before144 = $completeSnapshot();
$db->failOn = 'UPDATE `' . $modules . '`';
$runner->version(144);
verify($marker() === '1.4.3' && $completeSnapshot() === $before144, 'failed 144 marker write preserves data and schema');
verify((string) $runner->version(144) === '144' && $marker() === '1.4.4', 'native runner persists version 144 after retry');
verify($runner->version(144) === true, '144 upgrade is idempotent');
(new Migration_Version_144())->up();
require __DIR__ . '/../modules/nfse_nacional/install.php';
verify($completeSnapshot() === $before144, '144 upgrade, replay and reactivation preserve every business table');
verify(!$other->table_exists($renders), '144 leaves another company database untouched');
// Restore complete downloads without changing stored jobs or fiscal records.
$before145 = $completeSnapshot();
$db->failOn = 'UPDATE `' . $modules . '`';
$runner->version(145);
verify($marker() === '1.4.4' && $completeSnapshot() === $before145, 'failed 145 tracking preserves all data');
verify((string) $runner->version(145) === '145' && $marker() === '1.4.5', 'native runner persists 145 after retry');
verify($runner->version(145) === true, '145 is idempotent');
(new Migration_Version_145())->up();
require __DIR__ . '/../modules/nfse_nacional/install.php';
verify($completeSnapshot() === $before145, '145 replay preserves fiscal records and existing packages');
verify(!$other->table_exists($renders), '145 preserves the other company');

// Reproduce the 145 structure on the disposable database with a paused job.
$runs = $prefix . 'nfse_nacional_sync_runs';
$defaults = ['recovery_kind' => '', 'recovery_code' => '', 'recovery_version' => ''];
foreach ($defaults as $name => $value) {
    verify($db->field_exists($name, $runs), 'fresh installation includes ' . $name);
    $db->pdo->exec("ALTER TABLE `$runs` DROP COLUMN `$name`");
}
verify($db->insert($runs, [
    'scope' => nfse_nacional_scope(), 'issuer_tax_id' => '11222333000181', 'environment' => '2',
    'mode' => 'period', 'date_from' => '2026-11-01', 'date_to' => '2026-11-30', 'staff_id' => 7,
    'status' => 'failed', 'failures' => 5, 'last_error' => 'Offline failure', 'processed' => 50,
    'started_at' => $now, 'updated_at' => $now, 'next_run_at' => $now,
]), 'paused run before upgrade');
$before146 = $completeSnapshot();
$oldRuns = $before146[$runs]['rows'];
unset($before146[$runs]);
$db->failOn = 'ADD COLUMN `recovery_code`';
$failed = false;
try { $runner->version(146); } catch (RuntimeException $error) { $failed = true; }
verify($failed && $db->failOn === null && $marker() === '1.4.5', 'interrupted 146 leaves previous marker');
verify($db->field_exists('recovery_kind', $runs) && !$db->field_exists('recovery_code', $runs)
    && !$db->field_exists('recovery_version', $runs), 'only the first column was added');
$db->failOn = 'UPDATE `' . $modules . '`';
$runner->version(146);
verify($db->failOn === null && $marker() === '1.4.5', 'tracking failure after successful DDL can be retried');
$after146 = $completeSnapshot();
verify($after146[$runs]['rows'] === array_map(static fn($row) => $row + $defaults, $oldRuns),
    '146 preserves every run including period, failure count and progress with empty recovery fields');
verify(array_diff_key($after146, [$runs => true]) === $before146, '146 preserves all other schemas and rows including NSU and encrypted work');
verify((string) $runner->version(146) === '146' && $marker() === '1.4.6', 'native runner records 146 after retry');
verify($runner->version(146) === true, '146 is idempotent');
(new Migration_Version_146())->up();
require __DIR__ . '/../modules/nfse_nacional/install.php';
verify($completeSnapshot() === $after146, '146 replay and reactivation preserve data and schema');
verify(!$other->table_exists($runs), '146 leaves the other company untouched');

// Recreate a 146 database with an old delivery, an unfinished job and an encrypted part.
$jobs = $prefix . 'nfse_nacional_package_jobs';
$parts = $prefix . 'nfse_nacional_package_parts';
$links = $prefix . 'nfse_nacional_package_links';
$deliveries = $prefix . 'nfse_nacional_accounting_deliveries';
$chunks = $prefix . 'nfse_nacional_package_chunks';
$columns = [
    $jobs => ['delivery_mode' => 'attachment', 'retention_days' => 30, 'rendered_count' => 0],
    $parts => ['storage' => 'db'],
    $deliveries => ['delivery_mode' => 'attachment', 'link_expires_at' => null],
];
verify($db->table_exists($links), 'fresh installation includes package links');
$db->pdo->exec("DROP TABLE `$links`");
foreach ($columns as $table => $fields) {
    foreach (array_keys($fields) as $field) {
        verify($db->field_exists($field, $table), 'fresh installation includes ' . $field);
        $db->pdo->exec("ALTER TABLE `$table` DROP COLUMN `$field`");
    }
}
$db->pdo->exec("ALTER TABLE `$deliveries` MODIFY COLUMN `package_size` INT UNSIGNED NOT NULL");
$legacyZip = 'synthetic archive';
$legacyHash = hash('sha256', $legacyZip);
verify($db->insert($parts, ['job_id' => $jobId, 'part_number' => 1, 'sha256' => $legacyHash,
    'fingerprint' => $legacyHash, 'file_name' => 'legacy.zip', 'document_count' => 1, 'byte_size' => strlen($legacyZip)]), 'seed legacy part');
verify($db->insert($chunks, ['job_id' => $jobId, 'part_number' => 1, 'chunk_number' => 1,
    'payload_enc' => $model->crypto()->encrypt($legacyZip)]), 'seed encrypted chunk');
verify($db->insert($deliveries, ['issuer_tax_id' => '11222333000181', 'environment' => '2', 'month' => '2026-11',
    'direction' => 'issued', 'format' => 'both', 'fingerprint' => $legacyHash, 'recipients_hash' => $legacyHash,
    'recipients_enc' => $model->crypto()->encrypt('[]'), 'package_sha256' => $legacyHash, 'package_size' => strlen($legacyZip),
    'file_name' => 'legacy.zip', 'document_count' => 1, 'status' => 'sent', 'created_by' => 7,
    'created_at' => $now, 'updated_at' => $now, 'sent_at' => $now]), 'seed delivery history');
$before147 = $completeSnapshot();
foreach (['ADD COLUMN `storage`', 'CREATE TABLE IF NOT EXISTS `' . $links . '`', 'MODIFY COLUMN `package_size`'] as $failure) {
    $db->failOn = $failure;
    $failed = false;
    try { $runner->version(147); } catch (RuntimeException $e) { $failed = true; }
    verify($failed && $db->failOn === null && $marker() === '1.4.6', 'failed 147 DDL preserves marker at ' . $failure);
}
$db->failOn = 'UPDATE `' . $modules . '`';
$runner->version(147);
verify($db->failOn === null && $marker() === '1.4.6' && $db->table_exists($links), '147 tracking failure after DDL');
$after147 = $completeSnapshot();
verify(array_diff_key($after147, $columns, [$links => true]) === array_diff_key($before147, $columns),
    'all unrelated tables including NSU, recovery, encrypted XML, renders and chunks survive 147');
foreach ($columns as $table => $defaults) {
    verify($after147[$table]['rows'] === array_map(static fn($row) => $row + $defaults, $before147[$table]['rows']),
        '147 preserves old data and attachment defaults for ' . $table);
}
verify($model->crypto()->decrypt($db->get($chunks)->row_array()['payload_enc']) === $legacyZip, 'old chunk readable after 147');
verify((string) $runner->version(147) === '147' && $marker() === '1.4.7', 'native runner records 147 after retry');
verify($runner->version(147) === true, '147 is idempotent');
(new Migration_Version_147())->up();
require __DIR__ . '/../modules/nfse_nacional/install.php';
verify($completeSnapshot() === $after147, '147 replay and reactivation preserve all data and schema');
verify(!$other->table_exists($links), '147 does not touch another tenant');
verify($db->where('package_sha256', $legacyHash)->update($deliveries, ['package_size' => 4294967297])
    && (int) $db->where('package_sha256', $legacyHash)->get($deliveries)->row_array()['package_size'] === 4294967297, 'history supports over 4 GiB');

// 148 only changes the event reader. Preserve a valid link and the previous recovery state.
verify($db->insert($links, [
    'job_id' => $jobId, 'scope' => nfse_nacional_scope(), 'issuer_tax_id' => '11222333000181',
    'token_hash' => hash('sha256', 'fixture-link'), 'token_enc' => $model->crypto()->encrypt('fixture-link'),
    'expires_at' => gmdate('Y-m-d H:i:s', time() + 86400), 'created_at' => $now,
]), 'seed pre-upgrade link');
$before148 = $completeSnapshot();
$db->failOn = 'UPDATE `' . $modules . '`';
$runner->version(148);
verify($db->failOn === null && $marker() === '1.4.7' && $completeSnapshot() === $before148,
    'interrupted 148 tracking leaves the previous marker and all data intact');
verify((string) $runner->version(148) === '148' && $marker() === '1.4.8', 'native runner records 148 after retry');
verify($runner->version(148) === true, '148 is idempotent');
(new Migration_Version_148())->up();
require __DIR__ . '/../modules/nfse_nacional/install.php';
verify($completeSnapshot() === $before148, '148 preserves schema, NSU, recovery, encrypted documents, links and deadlines');
verify(!$other->table_exists($links), '148 leaves other companies untouched');
// Simulate a 1.4.8 install, retaining the link, queued job and encrypted chunks.
$requests = $prefix . 'nfse_nacional_package_mail_requests';
verify($db->table_exists($requests) && $db->field_exists('mail_request_id', $jobs)
    && $db->field_exists('summary_json', $jobs), 'fresh install includes the 149 fields and request log');
$db->pdo->exec("DROP TABLE `$requests`");
$db->pdo->exec("ALTER TABLE `$jobs` DROP COLUMN mail_request_id, DROP COLUMN summary_json");
$before149 = $completeSnapshot();
foreach (['ADD COLUMN `summary_json`', 'CREATE TABLE IF NOT EXISTS `' . $requests . '`'] as $failure) {
    $db->failOn = $failure;
    $failed = false;
    try { $runner->version(149); } catch (RuntimeException $e) { $failed = true; }
    verify($failed && $db->failOn === null && $marker() === '1.4.8', 'interrupted 149 DDL preserves marker at ' . $failure);
}
$db->failOn = 'UPDATE `' . $modules . '`';
$runner->version(149);
verify($db->failOn === null && $marker() === '1.4.8' && $db->table_exists($requests), '149 tracking failure after DDL');
$after149 = $completeSnapshot();
verify($after149[$jobs]['rows'] === array_map(static fn($row) => $row + ['mail_request_id' => '', 'summary_json' => null],
    $before149[$jobs]['rows']), '149 preserves existing jobs, including retention and delivery mode');
verify(array_diff_key($after149, [$requests => true, $jobs => true]) === array_diff_key($before149, [$jobs => true]),
    '149 preserves existing XMLs, NSU, events, links, archives and history');
verify((string) $runner->version(149) === '149' && $marker() === '1.4.9', 'native runner records 149 after retry');
verify($runner->version(149) === true, '149 is idempotent');
(new Migration_Version_149())->up();
require __DIR__ . '/../modules/nfse_nacional/install.php';
verify($completeSnapshot() === $after149, '149 replay and reactivation preserve data and schema');
verify(!$other->table_exists($requests), '149 leaves other companies untouched');
// Retain the previous idempotency key and frozen selection while updating routing.
verify($db->insert($requests, ['id' => str_repeat('b', 32), 'job_id' => $jobId, 'scope' => nfse_nacional_scope(),
    'issuer_tax_id' => '11222333000181', 'staff_id' => 7, 'recipients_hash' => $legacyHash, 'created_at' => $now]),
    'seed a retained 149 send request');
verify($db->where('id', $jobId)->update($jobs, ['mail_request_id' => str_repeat('b', 32), 'summary_json' => '{"total":1}']),
    'seed 149 composition');
$before150 = $completeSnapshot();
$db->failOn = 'UPDATE `' . $modules . '`';
$runner->version(150);
verify($db->failOn === null && $marker() === '1.4.9' && $completeSnapshot() === $before150,
    'interrupted 150 tracking preserves the previous marker and all tables');
verify((string) $runner->version(150) === '150' && $marker() === '1.5.0', 'native runner records 150 after retry');
verify($runner->version(150) === true, '150 is idempotent');
(new Migration_Version_150())->up();
require __DIR__ . '/../modules/nfse_nacional/install.php';
verify($completeSnapshot() === $before150, '150 preserves XML, NSU, prepared work, history, links, expiration and send requests');
verify(!$other->table_exists($requests), '150 leaves other companies untouched');
foreach ([151 => '1.5.1', 152 => '1.5.2'] as $version => $expected) {
    $previous = $marker();
    $advance = static fn() => $version === 152 ? $runner->to_latest() : $runner->version($version);
    $db->failOn = 'UPDATE `' . $modules . '`';
    $advance();
    verify($db->failOn === null && $marker() === $previous && $completeSnapshot() === $before150,
        "interrupted $version tracking preserves the previous marker and all tables");
    verify((string) $advance() === (string) $version && $marker() === $expected, "native runner records $version after retry");
    verify($advance() === true, "$version is idempotent");
    $class = 'Migration_Version_' . $version;
    (new $class())->up();
    require __DIR__ . '/../modules/nfse_nacional/install.php';
    verify($completeSnapshot() === $before150, "$version preserves schema, XML, NSU, jobs, links, expiration and send requests");
    verify(!$other->table_exists($requests), "$version leaves other companies untouched");
}
echo "OK: $case — upgrades 141→142→143→144→145→146→147→148→149→150→151→152, DDL and tracking failure/retry, replay, encryption, uniqueness and schema/data preservation verified in real MariaDB.\n";
