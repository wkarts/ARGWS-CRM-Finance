<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_408 extends CI_Migration
{
    public function up(): void
    {
        add_option('enable_estimate_requests', '0');
    }

    public function down(): void
    {
        // No schema changes were made by this release marker.
    }
}
