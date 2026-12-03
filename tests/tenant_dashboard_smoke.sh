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
    docker exec -e MYSQL_PWD="$root_password" "$database" mysql -uroot -e \
        "CREATE DATABASE finance_ci_tenant; GRANT ALL ON finance_ci_tenant.* TO 'argws_crm_ci'@'%';"
    routes=$(docker exec -i -u 33:33 "$web" php <<'PHP'
<?php
require '/app/modules/multiempresa/autoload.php';
use Multiempresa\Application\{App,CompanyRoutes,Installation,Modules,Provisioner};
$app = App::environment();
$admin = $app->auth->syncNative(1);
$org = $app->catalog->createOrganization($admin, 'Organização CI', 'acesso-ci');
(new Installation($app))->configure($admin, $org);
$id = (new Provisioner($app))->create($admin, ['admin_mode'=>'current', 'organization_id'=>$org,
    'name'=>'Empresa Efí CI', 'slug'=>'empresa-efi-ci', 'mode'=>'database',
    'connection'=>['host'=>getenv('ARGWS_DB_HOST'), 'database'=>'finance_ci_tenant',
        'username'=>getenv('ARGWS_DB_USER'), 'password'=>getenv('ARGWS_DB_PASSWORD')]]);
(new Modules($app))->makeAvailable($id,'gerencianet_gateway',true);
$routes = new CompanyRoutes($app);
echo $routes->key($id).' '.$routes->key(Installation::ID);
PHP
)
    read -r tenant_key primary_key <<< "$routes"
    [[ "$tenant_key" =~ ^[a-f0-9]{20}$ && "$primary_key" =~ ^[a-f0-9]{20}$ ]]
    effective=$("${request[@]}" -w '%{url_effective}' "$url/$tenant_key/__pme/start")
    [[ "$effective" == "$url/$tenant_key/admin"* ]]
    grep -Fq 'aria-label="Empresa atual: Empresa Efí CI"' "$page"
    csrf=$(sed -n 's/.*name="csrf" value="\([A-Za-z0-9_-]*\)".*/\1/p' "$page" | sed -n '1p')
    grep -Fq 'id="wrapper"' "$page"
    effective=$("${request[@]}" -w '%{url_effective}' "$url/$primary_key/admin")
    [[ "$effective" == "$url/$primary_key/admin"* ]]
    grep -Fq 'id="wrapper"' "$page"
    grep -Fq 'id="pme-company-selector"' "$page"
    test -n "$csrf"
    "${request[@]}" --data-urlencode "csrf=$csrf" --data-urlencode 'company_id=installation' "$url/$tenant_key/__pme/switch"
    echo 'SSO e painéis da empresa e da principal verificados por HTTP.'
)
tenant_dashboard_smoke
