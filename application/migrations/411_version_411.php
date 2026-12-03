<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_411 extends CI_Migration
{
    public function up(): void
    {
        $table = db_prefix() . 'staff_database_access';
        $staff = db_prefix() . 'staff';
        $this->db->query("CREATE TABLE IF NOT EXISTS `$table` (
            staff_id INT NOT NULL PRIMARY KEY,
            FOREIGN KEY (staff_id) REFERENCES `$staff` (staffid) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }

    public function down(): void
    {
        // Preserve explicit grants when rolling back the application.
    }
}
