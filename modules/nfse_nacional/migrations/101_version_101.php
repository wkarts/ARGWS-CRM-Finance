<?php
defined('BASEPATH') or exit('No direct script access allowed');
class Migration_Version_101 extends App_module_migration
{
    public function up()
    {
        // Exclusive automation choice uses the existing JSON. Never rewrite legacy preferences here.
    }
}
