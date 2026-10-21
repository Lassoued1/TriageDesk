#!/usr/bin/env bash
# Run on the provisioned server after the production environment approval.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/production-compose.sh"
: "${DEPLOY_URL:?Set DEPLOY_URL to the public HTTPS URL}"
[[ "$DEPLOY_URL" == https://* ]] || { echo 'DEPLOY_URL must use HTTPS.' >&2; exit 64; }

if [[ $# != 2 || ! "$1" =~ ^ghcr.io/[a-z0-9._/-]+:sha-[a-f0-9]{40}$ || ! "$2" =~ ^ghcr.io/[a-z0-9._/-]+:sha-[a-f0-9]{40}$ ]]; then
    echo 'usage: deploy.sh <app-image:sha-FULL_SHA> <web-image:sha-FULL_SHA>' >&2
    exit 64
fi
export APP_IMAGE="$1" CADDY_IMAGE="$2"

compose pull app worker scheduler caddy
compose up -d postgres redis --wait
# Stop every writer before migrating. Failure deliberately leaves the app closed.
compose stop caddy worker scheduler app
compose run --rm --no-deps app php artisan migrate --force
compose run --rm --no-deps app php artisan triagedesk:preflight
compose up -d --wait --wait-timeout 180

# Persist only after successful startup; backup/restore then use the same image.
release_file="${COMPOSE_PROJECT_DIR}/.release-images"
printf 'export APP_IMAGE=%q\nexport CADDY_IMAGE=%q\n' "$APP_IMAGE" "$CADDY_IMAGE" > "${release_file}.tmp"
mv "${release_file}.tmp" "${release_file}"
bash "${COMPOSE_PROJECT_DIR}/ops/smoke.sh" "$DEPLOY_URL"
