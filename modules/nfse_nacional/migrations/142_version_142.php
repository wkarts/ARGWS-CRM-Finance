<?php
defined('BASEPATH') or exit('No direct script access allowed');
class Migration_Version_142 extends App_module_migration
{
    public function up()
    {
        require_once __DIR__.'/../helpers/nfse_nacional_helper.php';
        require_once __DIR__.'/../autoload.php'; nfse_nacional_scope(); $ci = &get_instance();
        $table = db_prefix().'nfse_nacional_package_renders';
        $definition = \NfseNacional\PackageQueue::schema()['package_renders'];
        if ($ci->db->query("CREATE TABLE IF NOT EXISTS `{$table}` ({$definition}) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci") === false) {
            throw new RuntimeException('Não foi possível preparar o armazenamento temporário de DANFSe.');
        }
    }
}
