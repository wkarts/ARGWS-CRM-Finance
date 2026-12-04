<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_414 extends CI_Migration
{
    public function up(): void
    {
        add_option('show_staff_login_area_notice', '1');
    }

    public function down(): void
    {
        delete_option('show_staff_login_area_notice');
    }
}
