<?php
defined('BASEPATH') or exit('No direct script access allowed');
class Migration_Version_092 extends App_module_migration
{
    public function up()
    {
        // Optional numbering policy and encrypted collision history use existing scoped storage.
        // No rewrite of settings, credentials, document identities or sequences on upgrade.
    }
}
