<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_144 extends App_module_migration
{
    public function up()
    {
        $root = dirname(__DIR__);
        require_once $root.'/autoload.php';
        if (is_file(\Multiempresa\Perfex\Installer::configPath())) {
            $modules = new \Multiempresa\Application\Modules(\Multiempresa\Application\App::environment());
            $modules->reconcileRetired();
        }
    }
}
