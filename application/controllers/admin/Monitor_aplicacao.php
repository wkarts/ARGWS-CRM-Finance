<?php
defined('BASEPATH') or exit('No direct script access allowed');

use app\services\MonitorJournal;

class Monitor_aplicacao extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        if (!is_admin() || defined('PME_CONTEXT_READY')) { show_error('Acesso restrito à administração da empresa principal.', 403); }
        require_once APPPATH.'services/MonitorJournal.php';
        $this->output->set_header('Cache-Control: private, no-store');
    }

    public function index()
    {
        $this->load->view('admin/monitor_aplicacao', ['title'=>'Monitor da aplicação','report'=>$this->snapshot()]);
    }

    public function exportar()
    {
        $this->output->set_content_type('application/json')
            ->set_header('Content-Disposition: attachment; filename="diagnostico-crm-'.gmdate('Ymd-His').'.json"')
            ->set_output(json_encode($this->snapshot(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT));
    }

    private function rows($sql, &$unavailable, $section)
    {
        try {
            $result = $this->db->conn_id->query($sql);
            if ($result) { return $result->fetch_all(MYSQLI_ASSOC); }
        } catch (mysqli_sql_exception $e) {}
        $unavailable[] = $section;
        return [];
    }

    private function snapshot()
    {
        $now = time();
        $unavailable = [];
        $table = static fn($suffix) => '`'.str_replace('`', '``', db_prefix().$suffix).'`';
        $profile = getenv('ARGWS_COMPANY_DB_PROFILE');
        $docker = is_file('/.dockerenv') || is_file('/opt/argws-crm-provisioner/company-maintenance.php');
        $events = MonitorJournal::read();
        if ($profile) { $events = array_merge($events, MonitorJournal::read(dirname($profile))); }
        usort($events, static fn($a,$b) => $b['time'] <=> $a['time']);
        $samples = [];
        foreach ($events as $entry) {
            if (isset($entry['mysql'])) {
                $samples[] = ['time'=>$entry['time']] + $entry['mysql'];
                if (count($samples) === 120) { break; }
            }
        }
        $services = [];
        foreach (['manutencao','provisionamento'] as $key) {
            $enabled = $key === 'manutencao' ? getenv('ARGWS_COMPANY_MAINTENANCE') === '1' : (bool)$profile;
            $last = null;
            foreach ($events as $entry) {
                if ($entry['source'] === $key) { $last = $entry; break; }
            }
            $services[$key] = ['state'=>!$docker || !$enabled ? 'não configurado' : (!$last ? 'sem amostra' :
                ($now - $last['time'] > 180 ? 'sem sinal recente' : $last['state'])), 'last'=>$last];
        }
        $status = array_column($this->rows("SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Max_used_connections','Connection_errors_max_connections','Uptime')",$unavailable,'Indicadores MySQL'),'Value','Variable_name');
        $mysql = $this->rows('SELECT @@max_connections AS capacity, VERSION() AS version',$unavailable,'Servidor MySQL');
        $migrations = $this->rows('SELECT version FROM '.$table('migrations').' LIMIT 1',$unavailable,'Versão do banco');
        $modules = $this->rows('SELECT module_name,installed_version,active FROM '.$table('modules').' ORDER BY module_name',$unavailable,'Módulos');
        $cron = $this->rows("SELECT value FROM ".$table('options')." WHERE name='last_cron_run' LIMIT 1",$unavailable,'Cron');
        $jobs = [];
        $executions = [];
        $companies = [];
        $schemas = $this->rows("SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (".
            implode(',',array_map(fn($suffix)=>"'".$this->db->escape_str(db_prefix().'multiempresa_'.$suffix)."'",['jobs','execution_logs','companies'])).")",$unavailable,'Catálogo Multiempresa');
        $available = array_column($schemas,'TABLE_NAME');
        if (in_array(db_prefix().'multiempresa_jobs',$available,true)) {
            $jobs = $this->rows('SELECT id,type,status,created_at,started_at,finished_at,error_code FROM '.$table('multiempresa_jobs').' ORDER BY created_at DESC,id DESC LIMIT 100',$unavailable,'Fila e lotes');
        }
        if (in_array(db_prefix().'multiempresa_companies',$available,true)) {
            $companies = $this->rows('SELECT status,COUNT(*) AS total FROM '.$table('multiempresa_companies').' GROUP BY status',$unavailable,'Empresas');
        }
        if (in_array(db_prefix().'multiempresa_execution_logs',$available,true)) {
            $executions = $this->rows('SELECT created_at,stage,status,company_id,execution_id,duration_ms,details FROM '.$table('multiempresa_execution_logs').' ORDER BY created_at DESC,id DESC LIMIT 250',$unavailable,'Eventos Multiempresa');
        }
        foreach ($executions as $row) {
            $detail = json_decode($row['details'] ?? '', true);
            $events[] = ['time'=>(int)$row['created_at'],'source'=>'execucao','state'=>$row['status'],'reason'=>$row['stage'],
                'code'=>(int)($detail['driver_code'] ?? 0),'cause'=>preg_match('/^[a-z0-9_.-]{1,64}$/iD',(string)($detail['reason'] ?? '')) ? $detail['reason'] : '',
                'company'=>$row['company_id'],'execution'=>$row['execution_id'],'duration_ms'=>(int)$row['duration_ms']];
        }
        usort($events, static fn($a,$b) => $b['time'] <=> $a['time']);
        // Heartbeats have their own status cards and must not displace incident history.
        $events = array_values(array_filter($events, static fn($e)=>!in_array($e['state'],['ok','aguardando','desativado'],true)));
        $disk = @disk_free_space(MonitorJournal::LOG_DIR);
        return ['collected_at'=>gmdate(DATE_ATOM,$now),'timezone'=>date_default_timezone_get(),'crm'=>ARGWS_VERSION,
            'schema'=>$migrations[0]['version'] ?? null,'php'=>PHP_VERSION,'runtime'=>PHP_SAPI,'docker'=>$docker,
            'disk_free_bytes'=>$disk === false ? null : (int)$disk,'last_cron'=>(int)($cron[0]['value'] ?? 0),
            'mysql'=>($mysql[0] ?? []) + $status,'samples'=>$samples,'services'=>$services,'modules'=>$modules,'companies'=>$companies,
            'jobs'=>$jobs,'events'=>array_slice($events,0,250),'unavailable'=>$unavailable];
    }
}
