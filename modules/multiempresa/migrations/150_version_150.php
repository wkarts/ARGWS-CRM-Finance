<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_150 extends App_module_migration
{
    public function up()
    {
        require_once dirname(__DIR__).'/autoload.php';
        if (!defined('PME_CONTEXT_READY') && is_file(\Multiempresa\Perfex\Installer::configPath())) {
            \Multiempresa\Infrastructure\Schema::install(\Multiempresa\Application\App::environment()->db, 150);
        }
    }
}
