#!/usr/bin/env bash
# Run only against the separately named synthetic production rehearsal stack.
set -euo pipefail
if [[ "${COMPOSE_PROJECT_NAME:-}" != triagedesk-rehearsal ]]; then
    echo 'Refusing: COMPOSE_PROJECT_NAME must be triagedesk-rehearsal.' >&2
    exit 1
fi
source "$(dirname "${BASH_SOURCE[0]}")/production-compose.sh"
: "${BACKUP_DIR:=/backups}"
export BACKUP_DIR
mkdir -p "$BACKUP_DIR"
export AGE_IDENTITY_FILE="${BACKUP_DIR}/identity.txt"
export AGE_RECIPIENTS_FILE="${BACKUP_DIR}/recipients.txt"
if [[ ! -f "$AGE_IDENTITY_FILE" ]]; then
    age-keygen -o "$AGE_IDENTITY_FILE" 2>/dev/null
fi
age-keygen -y "$AGE_IDENTITY_FILE" > "$AGE_RECIPIENTS_FILE"

compose exec -T postgres sh -c 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"' <<'SQL'
CREATE TABLE ops_restore_probe (value text NOT NULL);
INSERT INTO ops_restore_probe VALUES ('before backup');
SQL
compose exec -T app sh -c 'printf "before backup" > storage/app/private/rehearsal.txt'
bash ops/backup.sh

# Change both stores; the restore must put both back and remove newer files.
compose exec -T postgres sh -c 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"' <<'SQL'
UPDATE ops_restore_probe SET value = 'after backup';
SQL
compose exec -T app sh -c 'printf "after backup" > storage/app/private/rehearsal.txt; touch storage/app/private/newer.txt'
db_archive="$(find "${BACKUP_DIR}/daily" -name 'db-*.dump.age' | sort | tail -1)"
storage_archive="${db_archive/db-/storage-}"
storage_archive="${storage_archive/.dump.age/.tar.age}"
I_UNDERSTAND_THIS_OVERWRITES=yes bash ops/restore.sh "$db_archive" "$storage_archive"

restored="$(compose exec -T postgres sh -c 'psql -tAc "SELECT value FROM ops_restore_probe" -U "$POSTGRES_USER" -d "$POSTGRES_DB"')"
[[ "$restored" == 'before backup' ]]
compose exec -T app sh -ec 'test "$(cat storage/app/private/rehearsal.txt)" = "before backup"; test ! -e storage/app/private/newer.txt'
compose exec -T postgres sh -c 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "DROP TABLE ops_restore_probe"'
compose exec -T app rm storage/app/private/rehearsal.txt
bash ops/smoke.sh http://caddy
echo '[rehearsal] encrypted database and attachment restore verified'
