<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_149 extends App_module_migration
{
    public function up()
    {
        require_once __DIR__ . '/../autoload.php';
        nfse_nacional_scope(); $ci = &get_instance(); $prefix = db_prefix() . 'nfse_nacional_';
        $debug = $ci->db->db_debug; $ci->db->db_debug = false;
        try {
            $table = $prefix . 'package_jobs';
            if (!$ci->db->table_exists($table)) { throw new RuntimeException('Conclua as atualizações anteriores dos pacotes mensais.'); }
            foreach (['mail_request_id'=>"CHAR(32) NOT NULL DEFAULT ''", 'summary_json'=>'TEXT NULL'] as $name=>$definition) {
                if (!$ci->db->field_exists($name, $table) && $ci->db->query("ALTER TABLE `{$table}` ADD COLUMN `{$name}` {$definition}") === false) {
                    throw new RuntimeException('Não foi possível atualizar os pacotes mensais. Repita a atualização.');
                }
            }
            $table = $prefix . 'package_mail_requests';
            $definition = \NfseNacional\PackageQueue::schema()['package_mail_requests'];
            if (!$ci->db->table_exists($table) && $ci->db->query("CREATE TABLE IF NOT EXISTS `{$table}` ({$definition}) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") === false) {
                throw new RuntimeException('Não foi possível registrar as solicitações de envio. Repita a atualização.');
            }
        } finally { $ci->db->db_debug = $debug; }
    }
}
