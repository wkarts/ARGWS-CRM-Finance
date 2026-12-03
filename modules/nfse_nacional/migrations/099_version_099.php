<?php
defined('BASEPATH') or exit('No direct script access allowed');
class Migration_Version_099 extends App_module_migration
{
    public function up()
    {
        // Native invoice preview integration only; preserve every fiscal record and preference.
    }
}
