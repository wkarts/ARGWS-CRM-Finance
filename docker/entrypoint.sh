#!/bin/sh
set -eu

config_dir="/var/lib/argws-crm/config"
config_file="$config_dir/app-config.php"
provisioned_file="$config_dir/provisioned"
app_config="/app/application/config/app-config.php"

prepare_storage_directories() {
    for directory in \
        "$config_dir" \
        /app/uploads \
        /app/temp \
        /app/application/cache \
        /app/application/logs \
        /app/modules/accounting/uploads \
        /app/modules/finance/uploads \
        /app/modules/fleet/uploads \
        /app/modules/hr_payroll/uploads \
        /app/modules/hr_profile/uploads \
        /app/modules/invoices_builder/uploads \
        /app/modules/ma/uploads \
        /app/modules/products/uploads \
        /app/modules/purchase/uploads \
        /app/modules/service_management/uploads \
        /app/modules/si_custom_theme/uploads \
        /app/modules/timesheets/uploads \
        /data \
        /config
    do
        mkdir -p "$directory"
        chown 33:33 "$directory"
    done
}

run_as_web_user() {
    if [ "$(id -u)" -eq 0 ]; then
        exec gosu www-data "$@"
    fi
    exec "$@"
}

if [ "$(id -u)" -eq 0 ]; then
    prepare_storage_directories
    # Keep Multiempresa's default private path stable across container replacements.
    module_state="/.multiempresa-$(php -r 'echo substr(hash("sha256", "/app"), 0, 16);')"
    if [ ! -e "$module_state" ] && [ ! -L "$module_state" ]; then
        install -d -m 0700 -o www-data -g www-data "$config_dir/multiempresa"
        ln -s "$config_dir/multiempresa" "$module_state"
    fi
fi

# phpMyAdmin cookie authentication uses a separate persistent encryption key.
gosu_user=""
if [ "$(id -u)" = 0 ]; then gosu_user="gosu www-data"; fi
$gosu_user php -r '
    $path = "/var/lib/argws-crm/config/phpmyadmin.key";
    umask(0077);
    $key = fopen($path, "c+b");
    if (!$key || !flock($key, LOCK_EX)) { exit(1); }
    if (fstat($key)["size"] === 0 && fwrite($key, random_bytes(32)) !== 32) { exit(1); }
    if (!is_dir("/tmp/argws-phpmyadmin") && !mkdir("/tmp/argws-phpmyadmin", 0700) && !is_dir("/tmp/argws-phpmyadmin")) { exit(1); }
'

# A instalação manual usa o volume de configuração, independente da imagem.
export CRM_MANUAL_MODULES_DIR="$config_dir/manual-modules"
mkdir -p "$CRM_MANUAL_MODULES_DIR"
if [ "$(id -u)" -eq 0 ]; then chown 33:33 "$CRM_MANUAL_MODULES_DIR"; fi
for entry in "$CRM_MANUAL_MODULES_DIR"/*; do
    [ -f "$entry/.crm-manual" ] && [ ! -L "$entry" ] || continue
    name=${entry##*/}
    [ -f "$entry/$name.php" ] || continue
    if [ ! -e "/app/modules/$name" ] && [ ! -L "/app/modules/$name" ]; then
        ln -s "$entry" "/app/modules/$name"
    fi
done

mkdir -p "$(dirname "$app_config")"
ln -sfn "$config_file" "$app_config"

# Only a port published on loopback can infer the local host's reverse proxy.
case "${ARGWS_HTTP_BIND:-}" in
    127.0.0.1|::1)
        ARGWS_STACK_HOST_PROXY=$(php -r '
            foreach (file("/proc/net/route", FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $fields = preg_split("/\s+/", trim($line));
                if (($fields[1] ?? "") === "00000000" && preg_match("/^[0-9A-Fa-f]{8}$/D", $fields[2])) {
                    echo inet_ntop(strrev(hex2bin($fields[2])));
                    break;
                }
            }')
        export ARGWS_STACK_HOST_PROXY
        ;;
esac

if [ "$1" = "frankenphp" ] && [ "${ARGWS_COMPANY_MAINTENANCE:-0}" = "1" ]; then
    run_as_web_user php /opt/argws-crm-provisioner/company-maintenance.php &
fi

if [ -s "$config_file" ] \
    && [ -s "$provisioned_file" ] \
    && ! grep -Eq '\[(base_url|encryption_key|db_hostname|db_username|db_password|db_name)\]' "$config_file"; then
    run_as_web_user "$@"
fi

if [ "$1" = "frankenphp" ]; then
    # Until setup finishes its database migrations, serve only the one-time setup route.
    run_as_web_user frankenphp run --config /etc/caddy/Caddyfile.unprovisioned --adapter caddyfile
fi

# Preserve CLI commands for diagnostics and the optional interactive provisioner.
run_as_web_user "$@"
