#!/bin/bash
set -euo pipefail
route_dir=$(mktemp -d)
project=finance-test-${GITHUB_RUN_ID:-$$}
cp deploy/production/compose.yaml "$route_dir/compose.yaml"
cp deploy/https/compose.yaml "$route_dir/https.yaml"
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
edge_stack=("${stack[@]}" -f "$route_dir/https.yaml")
cleanup() {
    "${edge_stack[@]}" down --remove-orphans --volumes >/dev/null || true
    sudo rm -rf "$route_dir"
}
trap cleanup EXIT
"${stack[@]}" up -d --wait database
"${stack[@]}" up -d --wait --wait-timeout 120 company-databases
"${stack[@]}" run --rm --no-deps company-databases --once
"${stack[@]}" config --format json | jq -e '(.services | has("edge") | not) and ([.services[] | (.ports // [])[] | .target] == [8080])'
"${stack[@]}" up -d --no-deps web
"${stack[@]}" exec -T -u 33:33 web php -r '
require "/app/modules/multiempresa/autoload.php";
$dir=dirname(Multiempresa\Perfex\Installer::configPath());
for ($attempt=0;$attempt<30;++$attempt) {
    clearstatcache();
    if (is_dir($dir) && is_writable($dir)) { exit(0); }
    sleep(1);
}
exit(1);'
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

# A fresh stack serves setup until provisioned. Then both Caddy configurations
# must dispatch the official module gateway through the host's HTTPS proxy.
web_port=$("${stack[@]}" port web 8080)
health_url="http://$web_port/modules/multiempresa/tenant.php?__pme_route=/__health"
headers=(-H 'Host: crm.example.test' -H 'X-Forwarded-Proto: https')
[[ $(curl -s -o /dev/null -w '%{http_code}' "${headers[@]}" "$health_url") == 404 ]]
"${stack[@]}" exec -T -u 33:33 web sh -c 'touch /var/lib/argws-crm/config/provisioned'
verify_gateway() {
    web_port=$("${stack[@]}" port web 8080)
    health_url="http://$web_port/modules/multiempresa/tenant.php?__pme_route=/__health"
    curl --retry 10 --retry-all-errors --retry-delay 1 -fsS "${headers[@]}" "$health_url" | jq -e '.module=="multiempresa" and .ready==true'
    [[ $(curl -s -o /dev/null -w '%{http_code}' "${headers[@]}" "http://$web_port/modules/multiempresa/install.php") == 404 ]]
}
verify_gateway
"${stack[@]}" exec -T -u 33:33 web sh -c 'echo "<?php" > /var/lib/argws-crm/config/app-config.php'
"${stack[@]}" restart web
verify_gateway

# Exercise the real TLS listener without a public CA or a live DNS zone.
"${edge_stack[@]}" up -d --no-deps edge
"${stack[@]}" exec -T -u 33:33 web sh -eu <<'SHELL'
umask 077
cert_dir=$(mktemp -d)
trap 'rm -rf "$cert_dir"' EXIT
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj '/CN=*.edge.example.test' \
    -addext 'subjectAltName=DNS:*.edge.example.test' \
    -keyout "$cert_dir/key.pem" -out "$cert_dir/cert.pem" 2>/dev/null
php -r '
require "/app/modules/multiempresa/autoload.php";
$dir=getenv("ARGWS_COMPANY_TLS_DIRECTORY");
for ($attempt=0;$attempt<30 && !Multiempresa\Integration\DockerTlsPublisher::online($dir);++$attempt) { sleep(1); }
$cert=file_get_contents($argv[1]."/cert.pem");
(new Multiempresa\Integration\TlsPublisher())->request("edge.example.test","publish",[
    "chain"=>$cert, "key"=>file_get_contents($argv[1]."/key.pem"),
]);
$ctx=stream_context_create(["ssl"=>["peer_name"=>"probe.edge.example.test","cafile"=>$argv[1]."/cert.pem","capture_peer_cert"=>true]]);
$socket=stream_socket_client("tls://edge:8443",$errno,$error,8,STREAM_CLIENT_CONNECT,$ctx);
if (!$socket) { exit(1); }
$peer=stream_context_get_options($socket)["ssl"]["peer_certificate"];
if (openssl_x509_fingerprint($cert)!==openssl_x509_fingerprint($peer)) { exit(1); }
echo "Certificado wildcard publicado, confirmado e servido pela stack HTTPS.\n";
' "$cert_dir"
SHELL
