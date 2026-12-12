<?php
defined('BASEPATH') or exit('No direct script access allowed');
class Migration_Version_148 extends App_module_migration
{
    public function up()
    {
        // Reader compatibility only. The existing recovery worker rechecks eligible
        // paused executions once under the new module version, from the persisted NSU.
    }
}
