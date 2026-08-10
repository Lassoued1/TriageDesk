#!/usr/bin/env bash
#
# Restore drill and real restore (DEPLOYMENT.md §6 / §9).
#
#   ops/restore.sh /srv/backups/daily/db-20260810T020000Z.dump.age \
#                  /srv/backups/daily/storage-20260810T020000Z.tar.age
#
# Run it quarterly against a scratch stack even when nothing is wrong. A backup
# nobody has restored is a hypothesis, and the day it stops being one is the
# worst possible day to test it.
set -euo pipefail

if [[ $# -lt 1 ]]; then
    echo "usage: $0 <db-dump.age> [storage-archive.age]" >&2
    exit 64
fi

db_archive="$1"
storage_archive="${2:-}"

: "${AGE_IDENTITY_FILE:=/srv/triagedesk/ops/age-identity.txt}"
: "${STORAGE_DIR:=/srv/triagedesk/storage/app}"
: "${COMPOSE_PROJECT_DIR:=/srv/triagedesk}"
: "${DB_DATABASE:=triagedesk}"
: "${DB_USERNAME:=triagedesk}"

# Refusing by default rather than asking: this script is also run by someone
# following a runbook at three in the morning.
if [[ "${I_UNDERSTAND_THIS_OVERWRITES:-no}" != "yes" ]]; then
    echo "This replaces the contents of ${DB_DATABASE} and ${STORAGE_DIR}." >&2
    echo "Re-run with I_UNDERSTAND_THIS_OVERWRITES=yes once you are sure." >&2
    exit 1
fi

echo "[restore] stopping the app so nothing writes underneath the restore"
docker compose --project-directory "${COMPOSE_PROJECT_DIR}" stop app horizon

echo "[restore] loading ${db_archive}"
age --decrypt --identity "${AGE_IDENTITY_FILE}" "${db_archive}" \
    | docker compose --project-directory "${COMPOSE_PROJECT_DIR}" exec -T postgres \
        pg_restore --clean --if-exists --no-owner -U "${DB_USERNAME}" -d "${DB_DATABASE}"

if [[ -n "${storage_archive}" ]]; then
    echo "[restore] unpacking ${storage_archive}"
    mkdir -p "${STORAGE_DIR}"
    age --decrypt --identity "${AGE_IDENTITY_FILE}" "${storage_archive}" | tar -C "${STORAGE_DIR}" -xf -
else
    echo "[restore] no storage archive given: attachments will 404 until one is restored" >&2
fi

echo "[restore] starting the app"
docker compose --project-directory "${COMPOSE_PROJECT_DIR}" start app horizon

echo "[restore] verifying the result"
docker compose --project-directory "${COMPOSE_PROJECT_DIR}" exec -T app php artisan triagedesk:preflight

cat <<'NOTE'

[restore] Automated part done. Now the part only a person can do (DEPLOYMENT §6):
  - open three tickets and check the thread, the attachments and the activity trail
  - log the drill result and its date in the ops journal (DEPLOYMENT §14)
NOTE
