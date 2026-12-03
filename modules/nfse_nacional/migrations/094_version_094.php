<?php
defined('BASEPATH') or exit('No direct script access allowed');
class Migration_Version_094 extends App_module_migration
{
    public function up()
    {
        // The new per-company preference has a backwards-compatible JSON default. No fiscal data is altered.
    }
}
