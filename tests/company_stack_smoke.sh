#!/bin/bash
set -euo pipefail
route_dir=$(mktemp -d)
project=finance-test-${GITHUB_RUN_ID:-$$}
cp deploy/production/compose.yaml "$route_dir/compose.yaml"
cat > "$route_dir/.env" <<EOF
COMPOSE_PROJECT_NAME=$project
ARGWS_CRM_IMAGE=argws-finance:stack-test
ARGWS_CRM_DATABASE_IMAGE=${1:-mysql:8.0}
ARGWS_DB_HOST=database
MYSQL_DATABASE=finance_stack_test
MYSQL_USER=finance_test
MYSQL_PASSWORD=$(openssl rand -hex 24)
MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)
ARGWS_HTTP_PORT=0
EOF
stack=(docker compose --project-directory "$route_dir" -f "$route_dir/compose.yaml")
cleanup() {
    "${stack[@]}" down --remove-orphans --volumes >/dev/null || true
    sudo rm -rf "$route_dir"
}
trap cleanup EXIT
"${stack[@]}" up -d --wait database
"${stack[@]}" run --rm --no-deps company-databases
"${stack[@]}" run --rm --no-deps company-databases
"${stack[@]}" up -d --no-deps web
"${stack[@]}" exec -T -u 33:33 web php < tests/company_stack_mysql.php
"${stack[@]}" exec -T web php -r '
foreach (["crm.example.test"=>200,"tenant.example.test"=>200,"unknown.example.test"=>403] as $host=>$expected) {
    $ctx=stream_context_create(["http"=>["ignore_errors"=>true]]);
    $ok=false; for ($i=0;$i<12;$i++) {
        @file_get_contents("http://localhost:8091/authorize?domain=".$host,false,$ctx);
        if (str_contains($http_response_header[0]??"", " ".$expected." ")) { $ok=true;break; }
        sleep(1);
    }
    if (!$ok) { fwrite(STDERR,"Estado de domínio divergente: ".$host." ".($http_response_header[0]??"sem resposta").PHP_EOL);exit(1); }
}'
