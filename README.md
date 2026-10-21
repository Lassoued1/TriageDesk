# TriageDesk

**An AI-assisted customer-support helpdesk.** Every incoming ticket is read, classified, prioritised and pre-answered by Claude — while a human agent approves every outgoing message.

[![quality](https://github.com/Lassoued1/TriageDesk/actions/workflows/quality.yml/badge.svg)](https://github.com/Lassoued1/TriageDesk/actions/workflows/quality.yml)
![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![Livewire 3](https://img.shields.io/badge/Livewire-3-FB70A9)
![Larastan level 8](https://img.shields.io/badge/Larastan-level%208-blue)
![Pest 3](https://img.shields.io/badge/Pest-418%20tests-8BC34A)
![License MIT](https://img.shields.io/badge/license-MIT-green)

Fully automated reply bots are risky and distrusted. TriageDesk takes the position companies actually deploy: **the AI does the reading and the drafting; the human does the judging and the sending.** It is a portfolio project — PHP × LLM engineering — and the engineering discipline (spec-first, test-traced, cost-audited) is part of the product.

---

## Status

All four sprints are **code-complete**; the release gate is **still open**. Three items on the S4 manual checklist are outstanding — the locale and guest-role walkthroughs (automated evidence only so far) and the NFR-1 stopwatch protocol, which needs a deployed instance. There is no `v1.0.0` tag and no public demo URL yet; [`docs/SPRINTS.md`](docs/SPRINTS.md) §8 tracks what is left.

Documentation-first: the full spec pack ([requirements](docs/SPECIFICATION.md), [test plan](docs/TEST_PLAN.md), [delivery plan](docs/SPRINTS.md), [ops guide](docs/DEPLOYMENT.md)) was written and frozen **before** feature code.

- [x] **Sprint 0 — Walking skeleton**: Laravel 12 scaffold, CI quality pipeline (Pint → Larastan 8 → Pest → gitleaks), Docker dev & prod topology, architecture tests live
- [x] **Sprint 1 — Ticketing core**: intake via email webhook / public form / REST API, threading, kanban workspace, roles — a complete helpdesk **with zero AI**
- [x] **Sprint 2 — AI triage**: structured classification with per-field confidence, manual-review routing, runtime settings, cost logging
- [x] **Sprint 3 — Grounded drafts + HITL**: article base, retrieval, streamed cited drafts, the approve-and-send loop
- [x] **Sprint 4 — Analytics & launch**: dashboards (incl. AI acceptance rate & cost), CSV export, EN/FR i18n, public read-only demo, GDPR commands, launch tooling

**418 tests, 1306 assertions.** Larastan level 8 with no baseline. Every MUST requirement maps to a named test.

---

## Screens

Captured from the seeded demo dataset — 121 tickets over 30 simulated days — by `node ops/screenshots.mjs`, so they can be regenerated rather than going stale in a folder.

| | |
|---|---|
| ![Ticket detail](docs/screenshots/ticket-detail.png) | ![Manual triage queue](docs/screenshots/triage-queue.png) |
| **Ticket detail** — the thread, the SLA state, the triage panel, and the draft editor with its canned responses. Note what it says under the send button. | **Manual triage queue** — what the model would not commit to, with the per-field confidence that sent it here. |
| ![Operations dashboard](docs/screenshots/dashboard-ops.png) | ![Cost dashboard](docs/screenshots/dashboard-cost.png) |
| **Operations** — median first response and resolution, SLA compliance, and daily volume with the weekend dip and one bad Friday. | **Cost** — euros and tokens per day, and a cache-hit rate that reads 0 % because that is the truth. |
| ![Ticket list](docs/screenshots/tickets-list.png) | ![Help centre](docs/screenshots/articles.png) |
| **Ticket list** — filters that combine, live SLA badges, and a CSV export carrying the same filters. | **Help centre** — the corpus drafts are grounded in, and the count that matters to retrieval. |

Taken as an agent. The demo guest sees the same screens with every write control gone — no draft editor, no status select, no help centre at all (§6.7); run the script without `SHOT_EMAIL` to capture that instead.

---

## How the AI works

1. Every inbound ticket dispatches a queued `TriageJob` — intake **never waits on the model** and succeeds even if every AI call fails.
2. All Claude calls go through one seam, `App\Ai\ClaudeGateway` (Claude Opus 4.8 via the official [`anthropic-ai/sdk`](https://github.com/anthropics/anthropic-sdk-php)); nothing else may touch the SDK — enforced by an architecture test.
3. Triage returns a **strict structured output** (`additionalProperties: false`): category, priority, sentiment, language, one-line summary — each field with a confidence score. The app never parses free text from the model.
4. Invalid output triggers exactly one retry; twice-invalid, or a minimum confidence below the threshold (default 0.70), routes the ticket to a **human triage queue** instead of guessing.
5. For replies, the top-4 relevant help-centre articles are retrieved by Postgres full-text search (weighted `tsvector`, cover-density ranking) and injected as grounding context.
6. The draft streams token by token (SSE) into the agent's editor — cited, and written in the **customer's** language; with no relevant article, an "ungrounded — verify before sending" banner appears instead of an invented source.
7. A human edits, approves, sends. The send path requires an approving user id (`reply_drafts.sent_by`), backed by a database CHECK constraint; **no code path can auto-send**.
8. Draft-versus-sent similarity is stored per reply; ≥ 0.95 counts as accepted — the dashboard shows the AI's **real acceptance rate**, not a vanity metric.
9. Every call logs model, tokens, cache reads, latency and cost (USD pricing converted at a fixed, documented rate) into an `ai_calls` audit table.
10. A 30-ticket golden set replays in CI (weekly and on demand) to catch prompt regressions; token caps and optional Haiku routing keep the live demo under **€10/month**.

### Two things that do not work as well as the brochure would say

Both are measured, documented and left visible rather than papered over.

**Full-text retrieval only bridges languages on shared vocabulary.** A French ticket about `SEPA`, `IBAN` and `PDF` finds the English article; a wholly French ticket against an English-only corpus retrieves nothing, and the reply comes back correctly in French but *ungrounded*. The fix is pgvector embeddings, scoped as v2 ([§12](docs/SPECIFICATION.md)). A test pins the current behaviour so it cannot regress quietly, and the demo corpus is bilingual for exactly this reason.

**The prompt-cache hit rate reads 0 %, and that is accurate.** The provider only caches a prefix above a model-dependent minimum (~1k tokens); our system prompts are shorter, so the cache breakpoint is accepted and silently ignored. The dashboard says so on screen rather than showing a number that looks like a bug. It will move when the prompts grow — not when the query is rewritten.

---

## Architecture

```mermaid
flowchart LR
  subgraph Channels
    E[Email provider<br/>inbound webhook]
    W[Public web form]
    A[REST API]
  end

  subgraph App["Laravel 12 application"]
    IN[Intake layer<br/>parser + threading]
    Q[(Redis queues<br/>queue:work)]
    TJ[TriageJob]
    RET[Article retrieval<br/>Postgres FTS]
    DR[Draft service<br/>SSE streaming]
    UI[Agent workspace<br/>Livewire 3]
    AN[Dashboards + CSV]
  end

  DB[(PostgreSQL 16)]
  CL[Claude API<br/>via ClaudeGateway]
  OUT[Outbound email]

  E --> IN
  W --> IN
  A --> IN
  IN --> DB
  IN --> Q
  Q --> TJ
  TJ --> CL
  TJ --> DB
  UI --> RET
  RET --> DB
  RET --> DR
  DR --> CL
  DR --> DB
  UI -->|human approval| OUT
  UI --> DB
  AN --> DB
```

The single edge worth reading twice is `UI -->|human approval| OUT`: it is the only path to a customer, and it starts at a person. Full architecture — data dictionary, API contracts, screen inventory, permissions matrix — in [`docs/SPECIFICATION.md`](docs/SPECIFICATION.md) §6.

---

## Product invariants — enforced by tests, not comments

| Invariant | Enforcement |
|---|---|
| **HITL is absolute** — no customer-facing message without human approval | `reply_drafts.sent_by` is required by a Postgres CHECK constraint the moment `sent_text` is written; an architecture test confines the `Mail` facade to the single send controller, and a behaviour test (TC-DRA-06) asserts no listener, job or command can dispatch customer mail without an approver |
| **Intake never depends on AI** — a ticket is always persisted, even if every AI call fails | AI work is queued and isolated; TC-INT-07 asserts a throwing gateway still yields a persisted ticket (status `new`, flagged `needs_manual_triage`) and a 2xx response |
| **Every AI decision is auditable and measurable** | One `ai_calls` row per call — model, tokens, cache reads, cost, latency, outcome — written by a gateway decorator, so "everything is logged" is structural rather than remembered (TC-TRI-05) |

Structural rules are guarded by [Pest architecture tests](tests/Feature/ArchitectureTest.php): the Anthropic SDK is usable only inside `App\Ai` (TC-ARC-01), every file declares `strict_types` (TC-ARC-02), no debug helpers survive a commit (TC-ARC-03).

---

## Scope (v1)

- **Intake ×3** — inbound-email webhook (signed, provider-swappable), public form (rate-limited, honeypot), authenticated REST endpoint; replies thread into the existing ticket via `Message-ID`/`References`
- **AI triage** — category / priority / sentiment / language / summary with per-field confidence; low confidence goes to a manual queue
- **Agent workspace** — kanban with drag-and-drop, filterable list, ticket detail with thread, internal notes and activity log, live SLA countdowns, canned responses
- **Suggested replies** — grounded in a markdown help-centre base, streamed with citations, human-approved send
- **Analytics** — ticket volumes, median FRT and resolution, SLA compliance, **AI acceptance rate**, cost per ticket, cache-hit rate, CSV export of both tickets and metrics
- **Admin, i18n, compliance** — runtime-tunable settings (no redeploy), EN/FR throughout with a key-parity test, read-only demo mode with nightly reset, retention purge and erasure-on-request

Out of scope for v1 (multi-tenancy, auto-send, live chat, pgvector retrieval): see the [v2 roadmap](docs/SPECIFICATION.md#11-out-of-scope-v1--v2-roadmap).

---

## Engineering discipline

- **Requirement traceability** — every MUST requirement maps to at least one named test (`it('… (FR-1.4)')`); the [matrix](docs/TEST_PLAN.md#4-traceability-matrix-fr--test-cases) is the source of truth. A requirement without a test is treated as not implemented.
- **Merge gate in CI** — Pint (PSR-12) → Larastan **level 8** (fix, don't baseline) → full Pest suite against real Postgres and Redis services → gitleaks secret scan.
- **No live API calls in tests** — all AI behaviour is faked at the `ClaudeGateway` seam, including invalid-JSON, rate-limit, 5xx and refusal branches.
- **AI regression harness** — an append-only golden set (30 labelled tickets, FR/EN mix) reports classification accuracy and confidence calibration in CI.
- **Cost discipline** — per-call cost accounting, an hourly spend alarm against the day's budget, token caps; the demo pre-generates AI output so visitors cost nothing.
- **Conventions** — `declare(strict_types=1)` everywhere, final classes, backed enums, conventional commits, work on `main`.

---

## Getting started

Prerequisites: PHP 8.3, Composer, Node 20+, Docker.

```bash
git clone <repo-url> triagedesk && cd triagedesk
```

```bash
docker compose up -d
```

```bash
composer setup
```

```bash
composer dev
```

The app serves on `http://localhost:8000`; outbound mail is caught by Mailpit at `http://localhost:8025`. AI features need an `ANTHROPIC_API_KEY` in `.env` — everything else, including the whole seeded demo, runs without one.

```bash
php artisan migrate:fresh --seed
```

That seeds the demo dataset: 121 tickets over 30 simulated days, 16 help-centre articles, pre-computed triage results and drafts, and five accounts (`admin@`, `agent@`, `nadia@`, `sam@`, `guest@triagedesk.test`, password `password`).

```bash
composer test
```

The full local gate: `pint --test` → `phpstan` → `pest`.

---

## Operating it

| Command | What it does |
|---|---|
| `php artisan triagedesk:preflight` | Decides the machine-checkable half of the go-live checklist; exits non-zero if the deployment is unfit to serve |
| `php artisan ai:ping` | One real call through the gateway — proves the key and the network during an incident |
| `php artisan ai:cost-alarm` | Hourly: warns when the day's AI spend has passed the configured budget |
| `php artisan tickets:purge` | Retention (NFR-4) — deletes tickets past the window, attachments included |
| `php artisan gdpr:anonymize {email}` | Erasure on request: keeps the statistics, removes the person |
| `php artisan demo:reset` | Restores the seeded demo state; scheduled nightly in demo mode |
| `ops/backup.sh` · `ops/restore.sh` · `ops/smoke.sh` | Nightly backup, restore drill, post-deploy smoke |

Details, runbooks and the ops journal: [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md).

Production uses `compose.prod.yml` and `.env.production` (start from `.env.production.example`). App and web images are built from the same revision. Public demos require a private `TRIAGEDESK_DEMO_STAFF_PASSWORD` for admin/agent accounts; the documented `password` applies to local fixtures and the read-only guest. See the ops guide before seeding or releasing.

---

## Documentation

| Read order | Document | Answers |
|---|---|---|
| 1 | [`docs/SPECIFICATION.md`](docs/SPECIFICATION.md) | What are we building? (master — requirements, AI design, architecture) |
| 2 | [`docs/SPRINTS.md`](docs/SPRINTS.md) | In what order? (sprint plan, exit gates, demo scripts) |
| 3 | [`docs/TEST_PLAN.md`](docs/TEST_PLAN.md) | How do we prove it works? (gates, traceability, golden set) |
| 4 | [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) | How does it run? (topology, CI/CD, backups, runbooks, GDPR ops) |
| — | [`CLAUDE.md`](CLAUDE.md) | Standing instructions for AI coding agents |
| — | [`docs/INDEX.md`](docs/INDEX.md) | Documentation map & rules of the pack |

---

## License

[MIT](LICENSE) © 2026 Ibrahim Lassoued
