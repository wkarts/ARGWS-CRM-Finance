<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Database_admin_access extends App_Controller
{
    public function check()
    {
        // The gateway requires both the explicit response header and the 204 status.
        if (!crm_can_open_phpmyadmin() || $this->app->is_db_upgrade_required()) {
            $this->output->set_status_header(403);
            return;
        }

        $this->output->set_header('Cache-Control: private, no-store')
            ->set_header('X-CRM-Database-Access: allowed')
            ->set_status_header(204);
    }
}
