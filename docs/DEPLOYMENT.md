# TriageDesk — Deployment & Operations Guide

| | |
|---|---|
| **Version** | 0.2 · 2026-10-20 |
| **Parent document** | [`SPECIFICATION.md`](./SPECIFICATION.md) v0.7 |
| **Scope** | Environments, production topology, CI/CD, configuration, backups, monitoring, security, GDPR ops, go-live, rollback, runbooks |

---

## 1. Environments

| Env | Where | Purpose | Data |
|---|---|---|---|
| **local** | Docker Compose on the dev laptop (no Docker? → Laravel Herd/`php artisan serve` + local Postgres/Redis fallback profile) | Development, all tests | Seeded fixtures; Mailpit catches all mail |
| **ci** | GitHub Actions runners | Merge gate + golden-set job | Ephemeral Postgres/Redis services |
| **prod (demo)** | 1 × EU VPS (Hetzner CX22, 2 vCPU / 4 GB, Falkenstein) | Public portfolio demo | Seeded demo data, nightly reset |

No separate staging: the prod compose file can be run locally (`docker compose -f compose.prod.yml`) for a pre-release rehearsal.

## 2. Production topology

```mermaid
flowchart TB
  U[Browser / Email provider] -->|HTTPS 443| C[Caddy<br/>auto-TLS, HSTS]
  C -->|php_fastcgi| APP[app container<br/>PHP-FPM 8.3 + Laravel 12]
  H[worker container<br/>artisan queue:work] --> R[(Redis)]
  S[scheduler container<br/>artisan schedule:work] --> APP
  APP --> R
  APP --> P[(PostgreSQL 16<br/>volume: pgdata)]
  H --> P
  H -->|HTTPS| CLAUDE[Claude API]
  APP -->|HTTPS<br/>streamed drafts| CLAUDE
  APP -->|SMTP/API| MAIL[Email provider]
  B[backup cron<br/>pg_dump + rclone] --> P
  B --> SB[(Offsite storage<br/>Hetzner Storage Box)]
```

Two images from one Dockerfile: `runtime` for `app`, `worker`, and `scheduler`, and `web` for Caddy with the same built public assets. PHP processes run as `www-data`; infrastructure images retain their upstream user configuration. Postgres, Redis, attachments, and Caddy state use named volumes. Database and Redis ports are not published. All PHP services share the attachment volume; attachments remain private and are downloaded through the authorized controller.

## 3. Build & release artifacts

- **Dockerfile**: Composer dependencies without dev packages, Vite assets, PHP 8.3 runtime with mbstring/pcntl/Postgres/Redis, and Caddy web target. Autoload generation and package discovery must succeed. Host secrets, stored attachments, compiled views, and cached configuration are excluded from the build.
- **GHCR**: `ghcr.io/lassoued1/triagedesk-app:sha-<full-commit>` and `ghcr.io/lassoued1/triagedesk-web:sha-<full-commit>`, also tagged `vX.Y.Z` on releases. Both images must use the same revision. `APP_IMAGE` and `CADDY_IMAGE` select them; successful deploys record these in the server's `.release-images`.
- **Versioning**: semver git tags; `v1.0.0` = end of Sprint 4 (release gate passed).
- **Migration policy**: expand/contract — releases only ship backward-compatible migrations (add column/table now, drop in a later release), so image rollback never needs a schema rollback.

## 4. Environment-variable matrix (production)

App-level vars (models, thresholds, demo mode) are specified in SPEC §7.1. Operational vars:

| Var | Example | Notes |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | Debug **must** be false (release checklist) |
| `APP_URL` | `https://triagedesk.example.com` | |
| `APP_KEY` | generated | Stored only in server env file |
| `DB_*` | postgres service creds | Random 32-char password |
| `REDIS_HOST` | `redis` | |
| `QUEUE_CONNECTION` | `redis` | Compose runs `queue:work`; 120 s timeout, 180 s retry-after, 130 s shutdown grace |
| `MAIL_MAILER` + provider keys | `smtp` | SMTP transport included; provider API transports may need extra dependencies |
| `INBOUND_WEBHOOK_SECRET` | random | Verified on every inbound call (FR-1.7) |
| `ANTHROPIC_API_KEY` | — | **Separate key for prod** with a spend limit set in the Anthropic console |
| `SITE_ADDRESS` | `support.example.com` | Passed to Caddy for automatic TLS; use `:80` only for local HTTP rehearsals |
| `SENTRY_DSN` (optional) | — | Error tracking |

Copy `.env.production.example` to `/srv/triagedesk/.env.production` (chmod 600, deploy-user owned), then fill it on the server. Generate a fresh `APP_KEY` with `php artisan key:generate --show`; keep it stable across releases. Never print the filled environment or a resolved Compose config in CI logs. Compose enforces container database/Redis hosts, production debug settings, Redis cache/sessions, and JSON stderr logs.

For a public synthetic demo, set `TRIAGEDESK_DEMO_MODE=true` and a private `TRIAGEDESK_DEMO_STAFF_PASSWORD` of at least 16 characters. Production seed/reset uses it for every admin/agent account; only the read-only guest keeps `password`. Missing staff credentials stop reset **before** truncation. Existing staff accounts are not overwritten by an idempotent seed: rotate any old published password explicitly, or reset an exclusively synthetic demo. Preflight rejects those accounts in production demo mode.

Always use `docker compose --env-file .env.production -f compose.prod.yml ...`, or source `ops/production-compose.sh` and use `compose ...`. `APP_ENV_FILE` may select another env file. The production scripts never use the development Compose file.

## 5. CI/CD pipeline (GitHub Actions)

| Stage | Trigger | Steps |
|---|---|---|
| **quality** | every push/PR | `pint --test` → `phpstan` → `pest` (Postgres+Redis services) → gitleaks secret scan |
| **build** | merge to `main`, tags | Docker build → push GHCR (`sha`, tag) |
| **deploy** | tag `v*` (manual approval) | SSH to VPS → `docker compose pull` → `php artisan migrate --force` → `docker compose up -d` → smoke script (§8.3) |
| **ai-regression** | manual / weekly / label `run-golden` | Golden-set run + report artifact (TEST_PLAN §6) |

All stages except AI regression live in `.github/workflows/quality.yml`; image publication waits for backend quality, frontend build/audit, script/workflow linting, and secret scanning. PRs never publish or deploy. **Before pushing a release tag**, configure GitHub's `production` environment with required reviewers and allowed release tags. The repository YAML alone cannot create that protection rule. Environment secrets: `PROD_HOST`, `PROD_USER`, `PROD_SSH_KEY`, `PROD_SSH_HOST_KEY` (pinned known-hosts line verified out of band); variable `DEPLOY_URL` is the public HTTPS URL. Golden runs use `ANTHROPIC_API_KEY_CI`. GHCR publishing uses the scoped `GITHUB_TOKEN`; the server needs registry read access if packages are private.

Provision `/srv/triagedesk` for the deploy user, install Docker Compose, Bash, curl, age, rclone, and configure the env file, firewall, DNS, registry login, offsite target and recipient keys. The workflow uploads only Compose and ops scripts, then invokes `ops/deploy.sh` with both immutable SHA image tags. It stops all writers, migrates, runs preflight, starts services, and runs smoke. Failed migrations/preflight leave the site closed for investigation. Initial deployments require data initialization **once**: run the selected image's `php artisan migrate --force` and, for synthetic demo data only, `php artisan db:seed --force` before the first preflight. Deploys never seed or reset data automatically.

## 6. Backups & restore

Implemented by `ops/backup.sh` (nightly cron) and `ops/restore.sh` (drills and real restores). Both abort on the first error: a script that carries on past a failure produces an archive nobody can restore from, and the day you find out is the worst possible one.

- **What**: nightly `pg_dump -Fc` + `storage/app` (attachments), 02:00 UTC. Both, always — the dump holds attachment *metadata*, so a database-only backup restores tickets whose files 404.
- Scripts explicitly select production Compose. Backups briefly stop Caddy and all PHP services so the DB and attachment volume agree, then restart them before rotation/upload. On backup failure an exit trap restarts services. Configure `CRON_TZ=UTC` where supported, or use a UTC host. Backups require a running, provisioned stack.
- **Rotation**: 7 daily + 4 weekly, encrypted with `age` before upload.
- **Where**: VPS-local `/srv/backups` + offsite Hetzner Storage Box via `rclone`.
- **Restore drill** (quarterly, and once before go-live): fresh compose stack → `pg_restore` latest dump → app boots → spot-check 3 tickets. Documented result logged in the ops journal section of this file.
- Restore requires **both** matching archives and `I_UNDERSTAND_THIS_OVERWRITES=yes`. It decrypts and validates them before downtime, stops Caddy/app/worker/scheduler, restores DB and attachment volume, runs preflight, then reopens the site. A failure after stopping leaves the site closed; investigate before restarting. Restore only trusted archives produced by this backup process. Set `AGE_RECIPIENTS_FILE`, `AGE_IDENTITY_FILE`, `BACKUP_DIR`, and `RCLONE_REMOTE`; keys and plaintext scratch files must live on protected disks.

## 7. Monitoring & alerting

| Signal | Tool | Alert |
|---|---|---|
| Uptime `/up` | UptimeRobot (free) | Email on 2 consecutive failures |
| Queue health | `compose ps worker`, `compose logs worker`, `compose exec app php artisan queue:failed` | Operator review; wire external notifications before launch if needed |
| AI spend | `ai:cost-alarm`, scheduled hourly against the day's budget (FR-6.2) + hard spend limit on the Anthropic key | Dashboard banner + `ai_cost_alarm` log event |
| Errors | JSON stderr via Docker logs; optional Sentry | Configure Docker log rotation on the host; review on deploy + weekly |
| Disk | `df` check in the nightly backup script | Email if > 80 % |

## 8. Go-live

### 8.1 Pre-deploy checklist

Run `php artisan triagedesk:preflight` on the server first. It decides everything
a machine can decide — `APP_DEBUG`, `APP_KEY`, HTTPS `APP_URL`, database and
migrations, attachment storage, Anthropic key presence, webhook secret, a mail
transport that actually delivers, the retention window, and the data gaps that
boot perfectly while being broken (no SLA policy, no active category, no
published article, demo mode with no guest account). It exits non-zero if the
deployment is unfit; `--strict` also fails on warnings.

What is left is the list that genuinely needs a person:

- [ ] CI quality stage green on the release tag; golden report reviewed
- [ ] Release gate of TEST_PLAN §2 satisfied (all sprint checklists logged)
- [ ] `triagedesk:preflight` green on the server
- [ ] `ai:ping` answers (proves the key works, not just that it is set)
- [ ] DNS A record → VPS; Caddy issues TLS; HSTS on
- [ ] Anthropic key has a provider-side spend limit
- [ ] ufw allows only 22/80/443; SSH keys-only + fail2ban active; unattended-upgrades on
- [ ] Backup cron installed (`ops/backup.sh`); **restore drill executed once** (`ops/restore.sh`), logged in §14

### 8.2 Deploy steps
1. Tag `vX.Y.Z` → approve the `production` environment in Actions.
2. Pipeline: pull image → `migrate --force` → `up -d` → automatic smoke.
3. Verify `worker` and `scheduler` are running with `compose ps` and inspect their logs. Verify assets load from `/build/assets/...` and the scheduler lists the retention/reset/cost commands.

### 8.3 Post-deploy smoke (automated script + eyeballs)
- `/up` returns 200; login works; locale switch works.
- Send a test email to the inbound address → ticket appears → triaged (labels + confidence) < 30 s.
- Open the ticket → generate draft → SSE streams → send → email received in the test inbox, thread appended.
- Dashboards render; cost dashboard shows the smoke calls; no JS/PHP errors in logs.

## 9. Rollback

1. `docker compose` back to the previous image tag (`sha` kept for the last 5 releases) → `up -d`. Schema stays compatible (expand/contract policy §3).
2. If data corruption: restore latest dump (§6) — accepted RPO for a demo: 24 h.
3. Post-mortem note in the ops journal; defect logged per TEST_PLAN §9.

## 10. Incident runbooks

**Claude API down / rate-limited** — Triage jobs retry; intake continues by design (FR-1.5). The worker drains retries when the API recovers. Verify explicitly with `php artisan ai:ping` (a real paid API call).

**Queue stuck** — Inspect `compose logs worker` and `compose exec app php artisan queue:failed`. Fix the cause, then `compose restart worker`; use `queue:retry` for selected failed jobs after review.

**Outbound mail failing** — Check provider dashboard + `failed_jobs`; switch `MAIL_MAILER` to SMTP fallback; re-send affected replies from the ticket UI (drafts are persisted, nothing lost).

**Disk full** — `docker system prune -f`, drop oldest local backups (offsite copies remain), verify log rotation.

**Compromise suspected** — Rotate: `APP_KEY` excluded (would invalidate sessions only), DB password, Anthropic key, SSH keys; redeploy from image; restore DB if integrity in doubt; write up.

## 11. GDPR operations (NFR-4)

- **Retention**: `tickets:purge` runs daily via scheduler; deletes tickets (+messages/attachments) older than `TRIAGEDESK_RETENTION_DAYS`.
- **Erasure request**: `php artisan gdpr:anonymize {email}` — blanks requester PII across tickets/messages, keeps aggregate stats; run within 30 days of request; log the execution.
- **Data inventory**: PII lives only in `tickets` (requester fields), `messages`, `attachments`; `ai_calls` holds no PII. Demo dataset is synthetic — the public instance contains no real personal data.
- **Privacy page**: states processing purpose, the Anthropic API sub-processor (no training on API data), retention period, contact.

## 12. Demo operations

- `demo:reset` scheduled nightly (03:00) when `TRIAGEDESK_DEMO_MODE=true` — restores the seeded state (SPEC §7.2) so the demo always looks alive and costs nothing per visitor.
- Guest credentials displayed on the demo landing page (S10); guest role is read-only (TC-ADM-03).
- First week after launch: check the cost dashboard daily against NFR-7 (< €10/month); tighten `maxTokens`/routing if needed.

## 13. Budget

| Item | €/month |
|---|---|
| Hetzner CX22 (EU) | ≈ 4 |
| Domain (amortised) | ≈ 1 |
| Email provider (free tier volume) | 0 |
| Claude API (demo pre-generates AI output; smoke + golden runs) | ≈ 1–3 |
| **Total** | **≈ 6–8 — within NFR-7 (< €10)** |

---

## 14. Ops journal

Append-only. Restore drills, incidents, and anything a future reader would
otherwise have to reconstruct from commit history. A drill that is not written
down did not happen — the point of the entry is the date, so the next quarterly
one is visibly overdue.

| Date | Event | Result | By |
|---|---|---|---|
| — | First server restore drill | *pending — required before go-live (§8.1)* | — |
| 2026-10-20 | Local isolated production rehearsal | PHP/web images build; 422 tests / 1322 assertions, Pint and Larastan clean; real age-encrypted DB + attachment restore recovers probe values and removes newer files; HTTP/auth-boundary/assets smoke passes. Synthetic data only; server TLS, offsite upload and real mail/AI remain unverified. | Codex |

---

## 15. Operator command reference

| Command | When | Notes |
|---|---|---|
| `php artisan triagedesk:preflight` | Before every deploy, and after a restore | Exits non-zero if the deployment is unfit. `--strict` also fails on warnings. Spends nothing. |
| `php artisan ai:ping` | Incident: triage retrying, drafts failing (§10) | One real call through the gateway — proves the key and the network, costs a few tokens, and lands in `ai_calls` like any other call. |
| `php artisan ai:cost-alarm` | Hourly by the scheduler | Compares spend since midnight to the daily threshold (FR-6.2). Keeps warning while the day stays over budget: the condition is still true. |
| `php artisan tickets:purge` | Daily by the scheduler | Retention (NFR-4). `--dry-run` to preview, `--days` to override. Reports how many unclosed tickets it took. |
| `php artisan gdpr:anonymize {email}` | Within 30 days of an erasure request | Keeps the statistics, removes the person. Log the execution in §14. |
| `php artisan demo:reset` | Nightly when `TRIAGEDESK_DEMO_MODE=true` | Truncates and reseeds (§12). Refuses without the flag. |
| `node ops/a11y.mjs <url>` | Before a release (NFR-6, TEST_PLAN §5) | Lighthouse accessibility on the five key screens; exits non-zero below the threshold (`A11Y_MIN`, default 90). Needs `npm i --no-save playwright lighthouse` — install both in one command, or npm prunes whichever is missing from package.json. |
| `node ops/screenshots.mjs <url>` | When the README images go stale | Same install note. `SHOT_EMAIL`/`SHOT_PASSWORD` for the agent view; otherwise the read-only guest. |
| `ops/backup.sh` | Nightly cron | §6. |
| `ops/restore.sh <db> <storage>` | Quarterly drill, and real restores | Both archives required; `I_UNDERSTAND_THIS_OVERWRITES=yes`; stops all writers and verifies preflight. |

## 16. Local production rehearsal

Use a separate project name and synthetic environment; never point these commands at real data. Create `.env.rehearsal` from the production example with a generated app key, synthetic DB/staff credentials, `SITE_ADDRESS=:80`, `HTTP_PORT=18080`, `HTTPS_PORT=18443`, `APP_URL=http://localhost:18080`, `SESSION_SECURE_COOKIE=false`, `TRIAGEDESK_DEMO_MODE=true`, and placeholder AI/webhook values. No AI calls are part of the rehearsal. Set `APP_IMAGE=triagedesk-app:rehearsal` and `CADDY_IMAGE=triagedesk-web:rehearsal`.

```bash
export APP_ENV_FILE=.env.rehearsal COMPOSE_PROJECT_NAME=triagedesk-rehearsal
source ops/production-compose.sh
compose build app caddy
compose up -d postgres redis --wait
compose run --rm --no-deps app php artisan migrate --force
compose run --rm --no-deps app php artisan db:seed --force
compose up -d --wait
bash ops/smoke.sh http://localhost:18080
```

Verify asset URLs from the login HTML return 200 and match the app's Vite manifest. Verify a file written in the attachment volume survives app recreation and is visible to the worker.

For the encrypted restore drill, build the local tools image (`docker build -f docker/ops-tools.Dockerfile -t triagedesk-ops:rehearsal .`). Run it on the rehearsal network with the Docker socket and only `ops/`, `compose.prod.yml`, and `.env.rehearsal` mounted read-only under `/work`, plus a writable scratch backup directory at `/backups`. Set `COMPOSE_PROJECT_NAME=triagedesk-rehearsal`, `APP_ENV_FILE=/work/.env.rehearsal`, and invoke `bash ops/rehearse.sh`. Docker socket access permits container control: this tool is for a trusted local machine. The script creates a probe table/file, runs the real age-encrypted backup, changes both stores, restores them, verifies both original values and removal of newer files, and runs smoke. It refuses other project names. Offsite upload is intentionally unconfigured for this local drill and emits a warning. Afterwards stop the rehearsal stack with `compose down`; do not remove development volumes.
