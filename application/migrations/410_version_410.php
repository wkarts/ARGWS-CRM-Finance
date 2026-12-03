<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_410 extends CI_Migration
{
    public function up(): void
    {
        $table = db_prefix() . 'clients';
        $columns = ['person_type' => 2, 'trade_name' => 191, 'rg' => 30, 'state_registration' => 30,
            'address_number' => 30, 'address_complement' => 191, 'address_district' => 100];
        foreach ($columns as $column => $length) {
            if (!$this->db->field_exists($column, $table)) {
                $this->db->query("ALTER TABLE `{$table}` ADD `{$column}` VARCHAR({$length}) NULL");
            }
        }
    }

    public function down(): void
    {
        // Preserve customer data on rollback.
    }
}
