#!/usr/bin/env bash
#
# Nightly backup (DEPLOYMENT.md §6): Postgres dump + attachment tree, encrypted
# with age, kept 7 daily / 4 weekly locally, mirrored offsite with rclone.
#
# Installed as a root cron entry on the VPS:
#   0 2 * * *  /usr/bin/bash /srv/triagedesk/ops/backup.sh >> /var/log/triagedesk-backup.log 2>&1
#
# Every failure aborts the run: a backup script that soldiers on past an error
# produces an archive nobody can restore from, and the only way to find out is
# the day you need it.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/production-compose.sh"

: "${BACKUP_DIR:=/srv/backups}"
: "${AGE_RECIPIENTS_FILE:=/srv/triagedesk/ops/age-recipients.txt}"
: "${RCLONE_REMOTE:=}"                 # e.g. hetzner:triagedesk — empty disables the offsite copy
: "${DISK_WARN_PERCENT:=80}"
: "${ALERT_EMAIL:=}"

stamp="$(date -u +%Y%m%dT%H%M%SZ)"
day_of_week="$(date -u +%u)"           # 7 = Sunday, kept as the weekly copy
target="${BACKUP_DIR}/daily"
mkdir -p "${target}" "${BACKUP_DIR}/weekly"

alert() {
    echo "[backup] $1" >&2
    if [[ -n "${ALERT_EMAIL}" ]] && command -v mail >/dev/null 2>&1; then
        echo "$1" | mail -s "TriageDesk backup: ${2:-problem}" "${ALERT_EMAIL}"
    fi
}

trap 'alert "Backup FAILED at line ${LINENO}; discard incomplete archives for ${stamp}." failure' ERR

# One consistent point across the database and attachment tree. The public
# demo is briefly unavailable; the EXIT trap reopens it even if backup fails.
compose stop caddy worker scheduler app
trap 'compose start app worker scheduler caddy' EXIT

# --- database ---------------------------------------------------------------
# -Fc (custom format) so a restore can be selective and parallel; plain SQL
# would force an all-or-nothing replay.
compose exec -T postgres sh -c 'pg_dump -Fc -U "$POSTGRES_USER" "$POSTGRES_DB"' \
    | age --recipients-file "${AGE_RECIPIENTS_FILE}" \
    > "${target}/db-${stamp}.dump.age"

# --- attachments ------------------------------------------------------------
# The dump holds the metadata; the files themselves live on disk (FR-1.6), so a
# database-only backup restores a ticket whose attachments 404.
compose run --rm --no-deps -T app tar -C /var/www/html/storage/app -cf - . \
    | age --recipients-file "${AGE_RECIPIENTS_FILE}" \
    > "${target}/storage-${stamp}.tar.age"

compose start app worker scheduler caddy
trap - EXIT

# --- rotation ---------------------------------------------------------------
if [[ "${day_of_week}" == "7" ]]; then
    cp "${target}/db-${stamp}.dump.age" "${BACKUP_DIR}/weekly/"
    cp "${target}/storage-${stamp}.tar.age" "${BACKUP_DIR}/weekly/"
fi

# Newest first, delete past the keep count. Two files per run, hence 14 and 8.
rotate() {
    local directory="$1" pattern="$2" keep="$3"
    find "$directory" -maxdepth 1 -type f -name "$pattern" -printf '%f\n' \
        | sort -r | tail -n +"$((keep + 1))" \
        | while IFS= read -r archive; do rm -- "${directory}/${archive}"; done
}
rotate "${target}" 'db-*.dump.age' 7
rotate "${target}" 'storage-*.tar.age' 7
rotate "${BACKUP_DIR}/weekly" 'db-*.dump.age' 4
rotate "${BACKUP_DIR}/weekly" 'storage-*.tar.age' 4

# --- offsite ----------------------------------------------------------------
# Local copies survive a bad deploy; only the offsite copy survives the host.
if [[ -n "${RCLONE_REMOTE}" ]]; then
    rclone sync "${BACKUP_DIR}" "${RCLONE_REMOTE}" --transfers 2 --checksum
else
    alert "RCLONE_REMOTE is unset: tonight's backup exists only on this host." "offsite copy skipped"
fi

# --- disk -------------------------------------------------------------------
used="$(df --output=pcent "${BACKUP_DIR}" | tail -1 | tr -dc '0-9')"
if (( used > DISK_WARN_PERCENT )); then
    alert "Backup volume is ${used}% full (warn at ${DISK_WARN_PERCENT}%)." "disk pressure"
fi

echo "[backup] ${stamp} ok — db + storage archived$( [[ -n "${RCLONE_REMOTE}" ]] && echo " and mirrored" )."
