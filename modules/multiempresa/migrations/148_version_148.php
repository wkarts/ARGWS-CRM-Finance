<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_148 extends App_module_migration
{
    public function up()
    {
        // No schema changes. Tenant gateway files are reconciled when preparing the private runtime.
    }
}
