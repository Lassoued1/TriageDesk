# TriageDesk — Deployment & Operations Guide

| | |
|---|---|
| **Version** | 0.1 · 2026-07-18 |
| **Parent document** | [`SPECIFICATION.md`](./SPECIFICATION.md) v0.4 |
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
  H[horizon container<br/>queue workers] --> R[(Redis)]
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

One Docker image, four containers (`app`, `horizon`, `scheduler`, plus `caddy`); `postgres` and `redis` as services with named volumes. All containers run as non-root.

## 3. Build & release artifacts

- **Dockerfile**: multi-stage — stage 1 `composer install --no-dev --optimize-autoloader`, stage 2 `npm ci && npm run build`, final stage `php:8.3-fpm-alpine` + built vendor/assets. Image pushed to **GHCR** tagged `sha-<short>` and, on releases, `vX.Y.Z`.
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
| `QUEUE_CONNECTION` | `redis` | Horizon supervises |
| `MAIL_MAILER` + provider keys | `postmark` | Outbound |
| `INBOUND_WEBHOOK_SECRET` | random | Verified on every inbound call (FR-1.7) |
| `ANTHROPIC_API_KEY` | — | **Separate key for prod** with a spend limit set in the Anthropic console |
| `HORIZON_*` auth | admin-only | Dashboard gated by admin login |
| `SENTRY_DSN` (optional) | — | Error tracking |

Secrets live in `/srv/triagedesk/.env` (chmod 600, owner deploy user) — never in the repo, never in the image. CI secrets: `GHCR_TOKEN`, `PROD_SSH_KEY`, `PROD_HOST`, `ANTHROPIC_API_KEY_CI` (golden set only).

## 5. CI/CD pipeline (GitHub Actions)

| Stage | Trigger | Steps |
|---|---|---|
| **quality** | every push/PR | `pint --test` → `phpstan` → `pest` (Postgres+Redis services) → gitleaks secret scan |
| **build** | merge to `main`, tags | Docker build → push GHCR (`sha`, tag) |
| **deploy** | tag `v*` (manual approval) | SSH to VPS → `docker compose pull` → `php artisan migrate --force` → `docker compose up -d` → smoke script (§8.3) |
| **ai-regression** | manual / weekly / label `run-golden` | Golden-set run + report artifact (TEST_PLAN §6) |

Deploy is a single job with an environment protection rule (`production`, manual approval) — one click, auditable.

## 6. Backups & restore

- **What**: nightly `pg_dump -Fc` + `storage/app` (attachments), 02:00 UTC.
- **Rotation**: 7 daily + 4 weekly, encrypted with `age` before upload.
- **Where**: VPS-local `/srv/backups` + offsite Hetzner Storage Box via `rclone`.
- **Restore drill** (quarterly, and once before go-live): fresh compose stack → `pg_restore` latest dump → app boots → spot-check 3 tickets. Documented result logged in the ops journal section of this file.

## 7. Monitoring & alerting

| Signal | Tool | Alert |
|---|---|---|
| Uptime `/up` | UptimeRobot (free) | Email on 2 consecutive failures |
| Queue health | Horizon dashboard (admin-gated) | Failed-job threshold notification |
| AI spend | In-app daily cost alarm (FR-6.2) + hard spend limit on the Anthropic key | Dashboard banner + log event |
| Errors | JSON logs (`daily` channel, 14-day rotation); optional Sentry | Review on deploy + weekly |
| Disk | `df` check in the nightly backup script | Email if > 80 % |

## 8. Go-live

### 8.1 Pre-deploy checklist
- [ ] CI quality stage green on the release tag; golden report reviewed
- [ ] Release gate of TEST_PLAN §2 satisfied (all sprint checklists logged)
- [ ] DNS A record → VPS; Caddy issues TLS; HSTS on
- [ ] `.env` complete on server (matrix §4 + SPEC §7.1); `APP_DEBUG=false`; prod Anthropic key with spend limit
- [ ] ufw allows only 22/80/443; SSH keys-only + fail2ban active; unattended-upgrades on
- [ ] Backup cron installed; **restore drill executed once**
- [ ] Demo seed + guest account ready; `TRIAGEDESK_DEMO_MODE=true`

### 8.2 Deploy steps
1. Tag `vX.Y.Z` → approve the `production` environment in Actions.
2. Pipeline: pull image → `migrate --force` → `up -d` → automatic smoke.
3. Verify Horizon supervisors running; scheduler heartbeat logged.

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

**Claude API down / rate-limited** — Symptom: triage jobs retrying, drafts erroring. Action: nothing destructive — intake continues by design (FR-1.5); workspace shows manual mode; Horizon drains retries when the API recovers. Verify with `php artisan ai:ping`.

**Queue stuck** — Horizon shows waiting jobs, no throughput. Action: `docker compose exec horizon php artisan horizon:terminate` (supervisor restarts it); check Redis memory; check for a poison job in `failed_jobs`, `queue:retry` after fix.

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
