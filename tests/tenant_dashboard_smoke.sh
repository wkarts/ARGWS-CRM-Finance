# Run inside docker_provision_smoke.sh against its authenticated disposable CRM.
tenant_dashboard_smoke() (
    set -euo pipefail
    test "$database_name" = argws_crm_ci
    page=$(mktemp)
    jar=$(mktemp)
    trap 'rm -f "$page" "$jar"' EXIT
    cp /tmp/argws-crm-admin-cookie "$jar"
    request=(curl -fsSL --max-time 120 --max-redirs 12 -b "$jar" -c "$jar" -o "$page")
    for mod in multiempresa gerencianet_gateway; do
        if [[ "$(mysql_web -e "SELECT COALESCE(MAX(active),0) FROM tblmodules WHERE module_name='$mod'")" != 1 ]]; then
            "${request[@]}" "$url/admin/modules"
            csrf=$(sed -n 's/.*name="csrf_token_name" value="\([a-f0-9]*\)".*/\1/p' "$page" | sed -n '1p')
            test -n "$csrf"
            "${request[@]}" --data-urlencode "csrf_token_name=$csrf" "$url/admin/modules/activate/$mod"
            [[ "$(mysql_web -e "SELECT active FROM tblmodules WHERE module_name='$mod'")" == 1 ]]
        fi
    done
    "${request[@]}" "$url/admin/monitor_aplicacao"
    grep -Fq 'Histórico MySQL' "$page"
    grep -Fq 'Baixar diagnóstico' "$page"
    "${request[@]}" "$url/admin/monitor_aplicacao/exportar"
    python3 - "$page" <<'PYREPORT'
import json, sys
with open(sys.argv[1]) as f:
    report = json.load(f)
assert report['docker'] and not report['unavailable'], report.get('unavailable')
assert int(report['mysql']['capacity']) >= int(report['mysql']['Threads_connected']) > 0
assert any(m['module_name'] == 'multiempresa' for m in report['modules'])
assert 'provisionamento' in report['services'] and 'events' in report and 'jobs' in report
PYREPORT
    docker exec -e MYSQL_PWD="$root_password" "$database" mysql -uroot -e \
        "CREATE DATABASE finance_ci_tenant; GRANT ALL ON finance_ci_tenant.* TO 'argws_crm_ci'@'%'; CREATE DATABASE finance_ci_second; GRANT ALL ON finance_ci_second.* TO 'argws_crm_ci'@'%';"
    hub=https://hub.example.test
    settings="$url/admin/settings?group=argws_platform"
    "${request[@]}" "$settings"
    csrf=$(sed -n 's/.*name="csrf_token_name" value="\([a-f0-9]*\)".*/\1/p' "$page" | sed -n '1p')
    grep -Fq 'id="crm_frame_ancestors"' "$page"
    test -n "$csrf"
    "${request[@]}" --data-urlencode "csrf_token_name=$csrf" --data-urlencode "settings[crm_frame_ancestors]=$hub" "$settings"
    expected_policy="content-security-policy: frame-ancestors 'self' $hub"
    frame_headers() {
        curl -fsS -D - -o /dev/null "$@" | tr -d '\r' | tr '[:upper:]' '[:lower:]'
    }
    headers=$(frame_headers "$url/admin/authentication")
    grep -Fxq "$expected_policy" <<< "$headers"
    if grep -q '^x-frame-options:' <<< "$headers"; then return 1; fi
    routes=$(docker exec -i -u 33:33 "$web" php -d display_errors=stderr -d log_errors=0 <<'PHP'
<?php
require '/app/modules/multiempresa/autoload.php';
use Multiempresa\Application\{App,CompanyRoutes,Installation,Modules,Provisioner};
$app = App::environment();
$admin = $app->auth->syncNative(1);
$org = $app->catalog->createOrganization($admin, 'Organização CI', 'acesso-ci');
(new Installation($app))->configure($admin, $org);
$provisioner = new Provisioner($app);
$create = static function (string $name, string $slug, string $database) use ($provisioner, $admin, $org) {
    return $provisioner->create($admin, ['admin_mode'=>'current', 'organization_id'=>$org,
        'name'=>$name, 'slug'=>$slug, 'mode'=>'database',
        'connection'=>['host'=>getenv('ARGWS_DB_HOST'), 'database'=>$database,
            'username'=>getenv('ARGWS_DB_USER'), 'password'=>getenv('ARGWS_DB_PASSWORD')]]);
};
$id = $create('Empresa Efí CI', 'empresa-efi-ci', 'finance_ci_tenant');
$second = $create('Empresa B CI', 'empresa-b-ci', 'finance_ci_second');
(new Modules($app))->makeAvailable($id,'gerencianet_gateway',true);
// Simulate an existing 4.1.2 company whose upgrade timed out while creating its ZIP.
$c = $app->catalog->company($id);
$pdo = $app->storage($c['mode'])->connect($app->vault->open($c['secrets'])['connection']);
$pdo->exec("INSERT INTO tblclients(company,datecreated) VALUES('Cliente anterior ao upgrade',NOW())");
$prior = (int)$c['schema_version'] - 1;
$pdo->exec("UPDATE tblmigrations SET version=".$prior);
$app->db->exec("UPDATE pme_companies SET schema_version=?,status='maintenance',error_code='core_updating' WHERE id=?",[$prior,$id]);
$app->db->exec('INSERT INTO pme_settings(name,value) VALUES(?,?)',['core:'.$id,$app->vault->seal([
    'status'=>'active','schema_version'=>$prior,'phase'=>'backup','backup'=>null
])]);
(new \Multiempresa\Application\Scheduler($app))->tick(true);
if ($app->catalog->company($id)['status'] !== 'active' ||
    (int)$pdo->query("SELECT COUNT(*) FROM tblclients WHERE company='Cliente anterior ao upgrade'")->fetchColumn() !== 1 ||
    (int)$pdo->query('SELECT version FROM tblmigrations')->fetchColumn() !== (int)$c['schema_version'] ||
    glob($app->state('backups/'.$id.'/*/snapshot.pme'))) {
    foreach ($app->db->all("SELECT stage,details FROM pme_execution_logs WHERE company_id=? AND status='failed' ORDER BY created_at DESC LIMIT 4",[$id]) as $log) {
        file_put_contents('php://stderr',json_encode($log)."\n");
    }
    throw new RuntimeException('Falha ao recuperar a empresa existente sem gerar backup. Estado: '.($app->catalog->company($id)['error_code'] ?? 'sem erro'));
}
$routes = new CompanyRoutes($app);
echo $routes->key($id).' '.$routes->key(Installation::ID).' '.$id.' '.$routes->key($second).' '.$second;
PHP
)
    read -r tenant_key primary_key tenant_id second_key second_id <<< "$routes"
    [[ "$tenant_key" =~ ^[a-f0-9]{20}$ && "$primary_key" =~ ^[a-f0-9]{20}$ ]]
    effective=$("${request[@]}" -w '%{url_effective}' "$url/$tenant_key/__pme/start")
    [[ "$effective" == "$url/$tenant_key/admin"* ]]
    grep -Fq 'aria-label="Empresa atual: Empresa Efí CI"' "$page"
    csrf=$(sed -n 's/.*name="csrf" value="\([A-Za-z0-9_-]*\)".*/\1/p' "$page" | sed -n '1p')
    grep -Fq 'id="wrapper"' "$page"
    ! grep -Fq 'menu-item-monitor-aplicacao' "$page" || return 1
    [[ "$(curl -sS --max-time 15 -b "$jar" -o /dev/null -w '%{http_code}' "$url/$tenant_key/admin/monitor_aplicacao/exportar")" == 403 ]]
    effective=$("${request[@]}" -w '%{url_effective}' "$url/$primary_key/admin")
    [[ "$effective" == "$url/$primary_key/admin"* ]]
    grep -Fq 'id="wrapper"' "$page"
    grep -Fq 'id="pme-company-selector"' "$page"
    test -n "$csrf"
    "${request[@]}" --data-urlencode "csrf=$csrf" --data-urlencode 'company_id=installation' "$url/$tenant_key/__pme/switch"
    for attempt in 1 2 3; do
        if [[ "$attempt" == 2 ]]; then
            docker exec -i -u 33:33 "$web" php <<'PHP'
<?php
require '/app/modules/multiempresa/autoload.php';
$app = \Multiempresa\Application\App::environment();
(new \Multiempresa\Application\GlobalSettings($app))->save($app->auth->syncNative(1), [
    'support_widget'=>['enabled'=>true,'base_url'=>'https://hub.invalid','token'=>'ci-public-token']
]);
PHP
        fi
        csrf=$(sed -n 's/.*name="csrf_token_name" value="\([a-f0-9]*\)".*/\1/p' "$page" | sed -n '1p')
        test -n "$csrf"
        effective=$("${request[@]}" -w '%{url_effective} %{num_redirects} %{time_total}' \
            --data-urlencode "csrf_token_name=$csrf" --data-urlencode "company_id=$tenant_id" "$url/admin/multiempresa/switch_company")
        read -r destination redirects duration <<< "$effective"
        [[ "$destination" == "$url/$tenant_key/admin"* && "$redirects" == 1 ]]
        grep -Fq 'aria-label="Empresa atual: Empresa Efí CI"' "$page"
        if [[ "$attempt" == 1 ]]; then
            if grep -Fq 'id="pme-support-widget"' "$page"; then return 1; fi
        else
            grep -Fq 'id="pme-support-widget"' "$page"
        fi
        echo "Entrada pelo seletor, tentativa $attempt: $duration s ($redirects redirecionamentos)"
        headers=$(frame_headers -b "$jar" "$url/$tenant_key/admin")
        grep -Fxq "$expected_policy" <<< "$headers"
        if grep -q '^x-frame-options:' <<< "$headers"; then return 1; fi
        csrf=$(sed -n 's/.*name="csrf" value="\([A-Za-z0-9_-]*\)".*/\1/p' "$page" | sed -n '1p')
        if [[ "$attempt" == 3 ]]; then
            effective=$("${request[@]}" -w '%{url_effective} %{num_redirects} %{time_total}' \
                --data-urlencode "csrf=$csrf" --data-urlencode "company_id=$second_id" "$url/$tenant_key/__pme/switch")
            read -r destination redirects duration <<< "$effective"
            [[ "$destination" == "$url/$second_key/admin" && "$redirects" == 1 ]]
            grep -Fq 'aria-label="Empresa atual: Empresa B CI"' "$page"
            echo "Troca de A para B pelo seletor: $duration s ($redirects redirecionamento)"
            csrf=$(sed -n 's/.*name="csrf" value="\([A-Za-z0-9_-]*\)".*/\1/p' "$page" | sed -n '1p')
            "${request[@]}" --data-urlencode "csrf=$csrf" --data-urlencode 'company_id=installation' "$url/$second_key/__pme/switch"
        else
            "${request[@]}" --data-urlencode "csrf=$csrf" --data-urlencode 'company_id=installation' "$url/$tenant_key/__pme/switch"
        fi
        grep -Fq 'id="wrapper"' "$page"
    done
    docker exec -i -u 33:33 "$web" php -d display_errors=stderr -d log_errors=0 <<'PHP'
<?php
require '/app/modules/multiempresa/autoload.php';
$app = \Multiempresa\Application\App::environment();
$actor = $app->auth->syncNative(1);
$id = $app->catalog->bySlug('acesso-ci','empresa-efi-ci')['id'];
$pattern = $app->state('backups/'.$id.'/*/snapshot.pme');
if (glob($pattern)) { throw new RuntimeException('Trocar de empresa criou um backup'); }
$jobs = new \Multiempresa\Application\ControlJobs($app);
$scheduled = $jobs->queueBackup($actor,$id,date('Y-m-d\TH:i',time()+3600));
$jobs->runOne();
if (glob($pattern)) { throw new RuntimeException('Backup agendado iniciou antes da hora'); }
$manual = $jobs->queueBackup($actor,$id);
$jobs->runOne();
if (count(glob($pattern)) !== 1) { throw new RuntimeException('Backup manual não concluiu'); }
$app->db->exec('UPDATE pme_jobs SET scheduled_at=? WHERE id=?',[time()-1,$scheduled]);
$jobs->runOne();
$done = $app->db->all("SELECT id FROM pme_jobs WHERE id IN (?,?) AND status='done'",[$scheduled,$manual]);
if (count($done) !== 2 || count(glob($pattern)) !== 2 || $app->catalog->company($id)['status'] !== 'active') {
    throw new RuntimeException('Falha no backup agendado');
}
PHP
    echo 'SSO e painéis da empresa e da principal verificados por HTTP.'
)
tenant_dashboard_smoke
