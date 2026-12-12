<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_147 extends App_module_migration
{
    public function up()
    {
        require_once __DIR__ . '/../autoload.php';
        nfse_nacional_scope(); $ci = &get_instance(); $prefix = db_prefix() . 'nfse_nacional_';
        $debug = $ci->db->db_debug; $ci->db->db_debug = false;
        try {
            $columns = [
                'package_jobs'=>['delivery_mode'=>"VARCHAR(12) NOT NULL DEFAULT 'attachment'", 'retention_days'=>'INT NOT NULL DEFAULT 30', 'rendered_count'=>'INT NOT NULL DEFAULT 0'],
                'package_parts'=>['storage'=>"VARCHAR(8) NOT NULL DEFAULT 'db'"],
                'accounting_deliveries'=>['delivery_mode'=>"VARCHAR(12) NOT NULL DEFAULT 'attachment'", 'link_expires_at'=>'DATETIME NULL'],
            ];
            foreach ($columns as $suffix => $fields) {
                $table = $prefix . $suffix;
                if (!$ci->db->table_exists($table)) { throw new RuntimeException('Conclua as atualizações anteriores dos pacotes mensais.'); }
                foreach ($fields as $name => $definition) {
                    if (!$ci->db->field_exists($name, $table) && $ci->db->query("ALTER TABLE `{$table}` ADD COLUMN `{$name}` {$definition}") === false) { throw new RuntimeException('Não foi possível atualizar os pacotes mensais. Repita a atualização.'); }
                }
            }
            foreach (\NfseNacional\PackageLinks::schema() as $suffix => $definition) {
                $table = $prefix . $suffix;
                if (!$ci->db->table_exists($table) && $ci->db->query("CREATE TABLE IF NOT EXISTS `{$table}` ({$definition}) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") === false) { throw new RuntimeException('Não foi possível criar os links temporários.'); }
            }
            // One link may contain many bounded ZIP parts whose combined size exceeds 4 GiB.
            $table = $prefix . 'accounting_deliveries';
            $sizeColumn = null;
            foreach ($ci->db->field_data($table) as $field) { if ($field->name === 'package_size') { $sizeColumn = $field; break; } }
            if ($sizeColumn === null) { throw new RuntimeException('Não foi possível conferir o histórico de pacotes. Repita a atualização.'); }
            if (stripos($sizeColumn->type, 'bigint') === false
                && $ci->db->query("ALTER TABLE `{$table}` MODIFY COLUMN `package_size` BIGINT UNSIGNED NOT NULL") === false) {
                throw new RuntimeException('Não foi possível ampliar o tamanho do histórico de pacotes. Repita a atualização.');
            }
        } finally { $ci->db->db_debug = $debug; }
    }
}
