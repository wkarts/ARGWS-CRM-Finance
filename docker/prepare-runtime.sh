#!/usr/bin/env bash
set -euo pipefail
case "$ARCH" in amd64|arm64) ;; *) exit 1 ;; esac
source_image=ghcr.io/wkarts/argws-crm-finance-base:1-php8.3-bookworm
digest_of() {
    docker buildx imagetools inspect "$1" | awk '$1 == "Digest:" { print $2 }'
}
source_digest=$(digest_of "$source_image")
[[ "$source_digest" =~ ^sha256:[0-9a-f]{64}$ ]]
recipe=$(sed -n '/ AS finance-runtime$/,/^FROM ${ARGWS_RUNTIME_IMAGE}/p' Dockerfile)
key=$(printf '%s\n' "$source_digest" "$recipe" | sha256sum | cut -c1-32)
repo=ghcr.io/wkarts/argws-crm-finance-runtime
tag="$repo:php83-$ARCH-$key"
if ! docker buildx imagetools inspect "$tag" >/dev/null 2>&1; then
    docker buildx build --platform "linux/$ARCH" --target finance-runtime \
        --build-arg "ARGWS_FRANKENPHP_IMAGE=$source_image@$source_digest" \
        --tag "$tag" --push .
fi
digest=$(digest_of "$tag")
[[ "$digest" =~ ^sha256:[0-9a-f]{64}$ ]]
echo "image=$repo@$digest" >> "$GITHUB_OUTPUT"
