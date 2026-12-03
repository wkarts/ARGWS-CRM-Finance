<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_147 extends App_module_migration
{
    public function up()
    {
        // No schema changes. SMTP and provisioning inherit the installation environment.
    }
}
