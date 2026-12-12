<?php
// CLI-only shared transactional fixtures for legacy and link package tests.
if (PHP_SAPI !== 'cli') { exit; }
use NfseNacional\{Crypto,Config};
/** Reuse the transactional CI adapter, adding explicit string job IDs and independent named locks. */
final class PackageTestDb {
    public NationalFixtureDatabase $inner; public bool $save_queries = false; public bool $db_debug = false;
    public function __construct() { $this->inner = new NationalFixtureDatabase(); }
    public function __call($name, $args) { $result = $this->inner->$name(...$args); return $result === $this->inner ? $this : $result; }
    public function delete($table) { $ids = array_column($this->inner->get($table)->result_array(), 'id'); $this->inner->tables[$table] = array_values(array_filter($this->inner->tables[$table] ?? [], fn($row) => !in_array($row['id'], $ids, true))); return true; }
    public function insert($table, $row) {
        $ids = [];
        if ((str_ends_with($table, '_package_jobs') || str_ends_with($table, '_package_mail_requests'))) { foreach ($this->inner->tables[$table] ?? [] as $key => $prior) { $ids[$key] = $prior['id']; $this->inner->tables[$table][$key]['id'] = $key + 1; } }
        $ok = $this->inner->insert($table, $row);
        foreach ($ids as $key => $id) { $this->inner->tables[$table][$key]['id'] = $id; }
        if ($ok && (str_ends_with($table, '_package_jobs') || str_ends_with($table, '_package_mail_requests'))) { $last = array_key_last($this->inner->tables[$table]); $this->inner->tables[$table][$last]['id'] = $row['id']; }
        return $ok;
    }
}
final class PackageTestModel {
    public array $configuration; private array $locks = [];
    public function __construct(public PackageTestDb $db) { $this->configuration = Config::defaults(); $this->configuration['package_delivery'] = 'attachment'; $this->configuration['provider']['tax_id'] = $GLOBALS['nationalTaxId']; }
    public function settings() { return $this->configuration; }
    public function crypto() { return new Crypto(str_repeat('package-test-key-',3), nfse_nacional_scope()); }
    public function table($suffix) { return db_prefix().'nfse_nacional_'.$suffix; }
    public function lock($key,$fn) { if (isset($this->locks[$key])) { throw new RuntimeException('Locked'); } $this->locks[$key]=true; try { return $fn(); } finally { unset($this->locks[$key]); } }
}
