<?php
defined('BASEPATH') or exit('No direct script access allowed');
class Migration_Version_097 extends App_module_migration
{
    public function up()
    {
        nfse_nacional_scope();
        $ci = &get_instance(); $table = db_prefix() . 'nfse_nacional_invoice_preferences';
        $debug = $ci->db->db_debug; $ci->db->db_debug = false;
        try {
            if (!$ci->db->table_exists($table)) { require __DIR__ . '/../install.php'; }
            // Read fresh metadata: native field_exists may cache the pre-ALTER column list in the same request.
            $columns = $ci->db->query('SHOW COLUMNS FROM `' . $table . '` WHERE Field = ?', ['automation_json']);
            if (!$columns || (!$columns->row_array()
                && $ci->db->query('ALTER TABLE `' . $table . '` ADD COLUMN `automation_json` TEXT NULL') === false)) {
                throw new RuntimeException('Não foi possível atualizar as preferências de automação das faturas. Execute novamente a atualização.');
            }
        } finally { $ci->db->db_debug = $debug; }
    }
}
