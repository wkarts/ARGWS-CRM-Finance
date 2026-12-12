<?php
defined('BASEPATH') or exit('No direct script access allowed');
class Migration_Version_146 extends App_module_migration
{
    public function up()
    {
        require_once __DIR__ . '/../autoload.php';
        nfse_nacional_scope(); $ci = &get_instance();
        $table = db_prefix() . 'nfse_nacional_sync_runs';
        if (!$ci->db->table_exists($table)) { throw new RuntimeException('Conclua as atualizações anteriores da sincronização.'); }
        $debug = $ci->db->db_debug; $ci->db->db_debug = false;
        try {
            foreach (['recovery_kind'=>"VARCHAR(20) NOT NULL DEFAULT ''", 'recovery_code'=>"VARCHAR(64) NOT NULL DEFAULT ''",
                'recovery_version'=>"VARCHAR(20) NOT NULL DEFAULT ''"] as $name => $definition) {
                if (!$ci->db->field_exists($name, $table)
                    && $ci->db->query("ALTER TABLE `{$table}` ADD COLUMN `{$name}` {$definition}") === false) {
                    throw new RuntimeException('Não foi possível atualizar a recuperação automática. Repita a atualização; notas e NSU foram preservados.');
                }
            }
        } finally { $ci->db->db_debug = $debug; }
    }
}
