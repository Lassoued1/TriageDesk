#!/usr/bin/env bash
#
# Post-deploy smoke (DEPLOYMENT.md §8.3, automated half).
#
#   ops/smoke.sh https://triagedesk.example
#
# Checks the things that are true or false without a person looking: the app is
# up, the public surfaces render, the authenticated ones are actually closed,
# and nothing 500s. The eyeball half of §8.3 — send a real email, watch a draft
# stream, receive the reply — stays in the runbook, because a script that
# claimed to have verified it would be worse than one that admits it did not.
set -euo pipefail

base="${1:-${APP_URL:-http://localhost:8000}}"
base="${base%/}"
failures=0

check() {
    local label="$1" path="$2" expected="$3"
    local status
    status="$(curl -sS --retry 5 --retry-connrefused --retry-delay 1 -o /dev/null -w '%{http_code}' --max-time 15 "${base}${path}" || echo 000)"

    if [[ "${status}" == "${expected}" ]]; then
        printf '  ok   %-28s %s -> %s\n' "${label}" "${path}" "${status}"
    else
        printf '  FAIL %-28s %s -> %s (expected %s)\n' "${label}" "${path}" "${status}" "${expected}"
        failures=$((failures + 1))
    fi
}

echo "[smoke] ${base}"

check "health endpoint"        /up        200
check "public contact form"    /contact   200
check "privacy notice"         /privacy   200
check "login screen"           /login     200

# Signed out, the workspace must redirect to the login screen rather than
# render. A 200 here would mean the auth middleware came off in a refactor —
# the single most expensive thing this script can catch.
check "workspace is closed"    /tickets   302
check "dashboards are closed"  /dashboard 302

# A route that does not exist should 404, not 500. If this one fails the error
# handler itself is broken, and every other result above is suspect.
check "error handling"         /no-such-page 404

# A rendered login page is insufficient if Caddy has a different asset build.
mapfile -t assets < <(curl -fsS --max-time 15 "${base}/login" | grep -oE '/build/assets/[^"<> ]+' | sort -u)
if (( ${#assets[@]} == 0 )); then
    echo '  FAIL login page has no production asset URLs' >&2
    failures=$((failures + 1))
fi
for asset in "${assets[@]}"; do
    check 'production asset' "$asset" 200
done

if (( failures > 0 )); then
    echo "[smoke] ${failures} check(s) failed — do not announce this deploy." >&2
    exit 1
fi

cat <<'NOTE'
[smoke] Automated checks passed. Still to do by hand (DEPLOYMENT §8.3):
  - email the inbound address; the ticket appears and is triaged in under 30 s
  - open it, generate a draft, watch the stream, approve and send
  - the reply lands in the test inbox and threads onto the same ticket
  - the cost dashboard shows the calls this smoke just made
NOTE
