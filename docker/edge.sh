#!/bin/sh
set -eu
if [ "$(id -u)" = 0 ]; then
    install -d -o 33 -g 33 -m 0700 /edge /edge/bundles /data/caddy /config/caddy
    exec gosu www-data "$0" "$@"
fi
config=/etc/caddy/finance-edge.Caddyfile
frankenphp run --config "$config" --adapter caddyfile &
server=$!
trap 'kill -TERM "$server" 2>/dev/null || true' TERM INT EXIT
last=''
while kill -0 "$server" 2>/dev/null; do
    # A bundle is atomically replaced by the module after its native ACME checks.
    manifest=$(find /edge/bundles -type f -name '*.pem' -exec sha256sum {} + | LC_ALL=C sort)
    revision=$(printf '%s' "$manifest" | sha256sum)
    if [ "$revision" != "$last" ] && frankenphp reload --force --config "$config" --adapter caddyfile; then
        current=$(find /edge/bundles -type f -name '*.pem' -exec sha256sum {} + | LC_ALL=C sort)
        if [ "$manifest" = "$current" ]; then
            last=$revision
            printf '%s\n' "$manifest" | while read -r digest file; do
                [ -n "$file" ] || continue
                receipt="/edge/$(basename "$file" .pem).loaded"
                printf '%s\n' "$digest" > "$receipt.tmp"
                mv "$receipt.tmp" "$receipt"
            done
        fi
    fi
    touch /edge/online
    sleep 3
done
wait "$server"
