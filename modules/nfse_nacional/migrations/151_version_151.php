<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_151 extends App_module_migration
{
    public function up()
    {
        // Query ordering/recovery only. No changes to stored fiscal documents,
        // confirmed NSUs, prepared packages, public links or mail history.
    }
}
