<?php
defined('BASEPATH') or exit('No direct script access allowed');
class Migration_Version_105 extends App_module_migration
{
    public function up()
    {
        // Display preference defaults are merged on read; never rewrite settings or drafts.
    }
}
