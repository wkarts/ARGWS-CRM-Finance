<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_150 extends App_module_migration
{
    public function up()
    {
        // Routing and company presentation only; retain all prepared packages,
        // public credentials, accounting deliveries, fiscal documents and NSUs.
    }
}
