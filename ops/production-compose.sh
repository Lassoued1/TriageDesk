#!/usr/bin/env bash
# Source from production scripts. Never accidentally operate on compose.yml.
: "${COMPOSE_PROJECT_DIR:=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
: "${APP_ENV_FILE:=${COMPOSE_PROJECT_DIR}/.env.production}"
export APP_ENV_FILE

if [[ -f "${COMPOSE_PROJECT_DIR}/.release-images" ]]; then
    source "${COMPOSE_PROJECT_DIR}/.release-images"
fi

compose() {
    docker compose --project-directory "${COMPOSE_PROJECT_DIR}" \
        --env-file "${APP_ENV_FILE}" -f "${COMPOSE_PROJECT_DIR}/compose.prod.yml" "$@"
}
