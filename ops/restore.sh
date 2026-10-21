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
source "$(dirname "${BASH_SOURCE[0]}")/production-compose.sh"

if [[ $# != 2 ]]; then
    echo "usage: $0 <db-dump.age> <storage-archive.age>" >&2
    exit 64
fi

db_archive="$1"
storage_archive="$2"

: "${AGE_IDENTITY_FILE:=/srv/triagedesk/ops/age-identity.txt}"

# Refusing by default rather than asking: this script is also run by someone
# following a runbook at three in the morning.
if [[ "${I_UNDERSTAND_THIS_OVERWRITES:-no}" != "yes" ]]; then
    echo 'This replaces the production database and attachment volume.' >&2
    echo "Re-run with I_UNDERSTAND_THIS_OVERWRITES=yes once you are sure." >&2
    exit 1
fi

# Authenticate/decrypt both archives before stopping or replacing anything.
scratch="$(mktemp -d)"
trap 'rm -rf -- "${scratch}"' EXIT
age --decrypt --identity "${AGE_IDENTITY_FILE}" "$db_archive" > "${scratch}/db.dump"
age --decrypt --identity "${AGE_IDENTITY_FILE}" "$storage_archive" > "${scratch}/storage.tar"
tar -tf "${scratch}/storage.tar" >/dev/null

echo "[restore] stopping the app so nothing writes underneath the restore"
compose stop caddy worker scheduler app

echo "[restore] loading ${db_archive}"
compose exec -T postgres sh -c 'pg_restore --exit-on-error --clean --if-exists --no-owner -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < "${scratch}/db.dump"

echo "[restore] unpacking ${storage_archive}"
# Fixed container path: remove files left over from after the backup as well.
compose run --rm --no-deps -T app sh -ec \
    'find /var/www/html/storage/app -mindepth 1 -delete; tar -C /var/www/html/storage/app -xf -' \
    < "${scratch}/storage.tar"

echo "[restore] starting the app"
compose run --rm --no-deps app php artisan triagedesk:preflight
compose start app worker scheduler caddy

echo "[restore] verifying the result"
compose exec -T app php artisan triagedesk:preflight

cat <<'NOTE'

[restore] Automated part done. Now the part only a person can do (DEPLOYMENT §6):
  - open three tickets and check the thread, the attachments and the activity trail
  - log the drill result and its date in the ops journal (DEPLOYMENT §14)
NOTE
