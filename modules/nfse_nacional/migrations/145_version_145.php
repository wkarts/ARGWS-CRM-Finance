<?php
defined('BASEPATH') or exit('No direct script access allowed');
class Migration_Version_145 extends App_module_migration
{
    public function up()
    {
        // NOOP: restore one complete package and one consolidated closing download.
        // Preserve fiscal archives, NSU, settings and existing preparation jobs.
    }
}
