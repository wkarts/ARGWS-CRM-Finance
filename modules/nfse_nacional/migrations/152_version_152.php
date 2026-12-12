<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_152 extends App_module_migration
{
    public function up()
    {
        // Read-only ADN transport recovery. No schema or stored-data changes.
        // Existing notes, confirmed NSUs, packages and mail history stay intact.
    }
}
