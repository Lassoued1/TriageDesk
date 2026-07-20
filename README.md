# TriageDesk

**An AI-assisted customer-support helpdesk.** Every incoming ticket is read, classified, prioritised and pre-answered by Claude — while a human agent approves every outgoing message.

<!-- Once the GitHub remote exists, add the CI badge:
[![quality](https://github.com/OWNER/triagedesk/actions/workflows/quality.yml/badge.svg)](https://github.com/OWNER/triagedesk/actions/workflows/quality.yml)
-->
![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![Livewire 3](https://img.shields.io/badge/Livewire-3-FB70A9)
![Larastan level 8](https://img.shields.io/badge/Larastan-level%208-blue)
![Pest 3](https://img.shields.io/badge/Pest-3-8BC34A)
![License MIT](https://img.shields.io/badge/license-MIT-green)
![Status pre--release](https://img.shields.io/badge/status-0.x%20pre--release-orange)

Fully automated reply bots are risky and distrusted. TriageDesk takes the position companies actually deploy: **the AI does the reading and the drafting; the human does the judging and the sending.** It is a portfolio project — PHP × LLM engineering — and the engineering discipline (spec-first, test-traced, cost-audited) is part of the product.

---

## Status & roadmap

Documentation-first: the full spec pack ([requirements](docs/SPECIFICATION.md), [test plan](docs/TEST_PLAN.md), [delivery plan](docs/SPRINTS.md), [ops guide](docs/DEPLOYMENT.md)) was written and frozen **before** feature code. Versioning is `0.x` until launch; `v1.0.0` is tagged at the end of Sprint 4.

- [x] **Sprint 0 — Walking skeleton**: Laravel 12 scaffold, CI quality pipeline (Pint → Larastan 8 → Pest → gitleaks), Docker dev & prod topology, architecture tests live
- [ ] **Sprint 1 — Ticketing core**: intake via email webhook / public form / REST API, threading, kanban workspace, roles — a complete helpdesk **with zero AI**
- [ ] **Sprint 2 — AI triage**: structured classification with per-field confidence, manual-review routing, runtime settings, cost logging
- [ ] **Sprint 3 — Grounded drafts + HITL**: article base, retrieval, streamed cited drafts, the approve-and-send loop
- [ ] **Sprint 4 — Analytics & launch**: dashboards (incl. AI acceptance rate & cost), EN/FR i18n, public read-only demo, `v1.0.0`

---

## How the AI works

1. Every inbound ticket dispatches a queued `TriageJob` — intake **never waits on the model** and succeeds even if every AI call fails.
2. All Claude calls go through one seam, `App\Ai\ClaudeGateway` (Claude Opus 4.8 via the official [`anthropic-ai/sdk`](https://github.com/anthropics/anthropic-sdk-php)); nothing else may touch the SDK — enforced by an architecture test.
3. Triage returns a **strict structured output** (`additionalProperties: false`): category, priority, sentiment, language, one-line summary — each field with a confidence score. The app never parses free text from the model.
4. Invalid output triggers exactly one retry; twice-invalid or minimum confidence below the threshold (default 0.70) routes the ticket to a **human triage queue** instead of guessing.
5. For replies, the top-4 relevant help-centre articles are retrieved via Postgres full-text search and injected as grounding context.
6. The draft streams token-by-token (SSE) into the agent's editor — cited, and written in the **customer's language**; if no relevant article exists, an "ungrounded — verify before sending" banner appears.
7. A human edits, approves, sends. The send path requires an approving user id (`reply_drafts.sent_by`); **no code path can auto-send**.
8. Draft-vs-sent similarity is stored per reply; ≥ 0.95 counts as "accepted" — the dashboard shows the AI's **real acceptance rate**, not a vanity metric.
9. Every call logs model, tokens, cache reads, latency and cost (USD pricing converted at a fixed, documented rate) into an `ai_calls` audit table.
10. A 30-ticket golden set replays in CI (weekly + on demand) to catch prompt regressions; prompt caching, token caps and optional Haiku routing keep the live demo under **€10/month**.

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
    Q[(Redis queues<br/>Horizon)]
    TJ[TriageJob]
    DR[Draft service<br/>SSE streaming]
    UI[Agent workspace<br/>Livewire 3]
    AN[Dashboards]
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
  UI --> DR
  DR --> CL
  UI --> OUT
  UI --> DB
  AN --> DB
```

Full architecture — data dictionary, API contracts, screen inventory, permissions matrix — in [`docs/SPECIFICATION.md`](docs/SPECIFICATION.md) §6.

---

## Product invariants — enforced by tests, not comments

| Invariant | Enforcement |
|---|---|
| **HITL is absolute** — no customer-facing message without human approval | `reply_drafts.sent_by` is NOT NULL on every send; a repository-wide behaviour test (TC-DRA-06) asserts no listener/job/command dispatches outbound customer mail without it |
| **Intake never depends on AI** — a ticket is always persisted, even if every AI call fails | AI work is queued and isolated; TC-INT-07 asserts a throwing gateway still yields a persisted `untriaged` ticket and a 2xx response |
| **Every AI decision is auditable and measurable** | One `ai_calls` row per call — model, tokens, cache reads, cost, latency, outcome (TC-TRI-05); surfaced on the cost & AI dashboards |

Structural rules are guarded by [Pest architecture tests](tests/Feature/ArchitectureTest.php) that already run in CI: the Anthropic SDK is only usable inside `App\Ai` (TC-ARC-01), every file declares `strict_types` (TC-ARC-02), no debug helpers survive a commit (TC-ARC-03).

---

## Scope (v1)

- **Intake ×3** — inbound-email webhook (signed, provider-swappable), public form (rate-limited, honeypot), authenticated REST endpoint; replies thread into the existing ticket via `Message-ID`/`References`
- **AI triage** — category / priority / sentiment / language / summary with per-field confidence; low confidence goes to a manual queue
- **Agent workspace** — kanban with drag-and-drop, filterable list, ticket detail with thread + internal notes + activity log, SLA countdowns, canned responses
- **Suggested replies** — grounded in a markdown help-centre base, streamed with citations, human-approved send
- **Analytics** — ticket volumes, FRT/resolution, SLA compliance, **AI acceptance rate**, cost per ticket, cache hit rate
- **Admin & i18n** — runtime-tunable settings (no redeploy), EN/FR from day one, read-only demo mode with nightly reset

Out of scope for v1 (multi-tenancy, auto-send, live chat, pgvector retrieval): see the [v2 roadmap](docs/SPECIFICATION.md#11-out-of-scope-v1--v2-roadmap).

---

## Engineering discipline

- **Requirement traceability** — every MUST requirement maps to at least one named test (`it('… (FR-1.4)')`); the [matrix](docs/TEST_PLAN.md#4-traceability-matrix-fr--test-cases) is the source of truth. A requirement without a test is treated as not implemented.
- **Merge gate in CI** — Pint (PSR-12) → Larastan **level 8** (fix, don't baseline) → full Pest suite against real Postgres/Redis services → gitleaks secret scan.
- **No live API calls in tests** — all AI behaviour is faked at the `ClaudeGateway` seam, including invalid-JSON, rate-limit, 5xx and refusal branches.
- **AI regression harness** — an append-only golden set (30 labelled tickets, FR/EN mix) reports classification accuracy and confidence calibration in CI.
- **Cost discipline** — per-call cost accounting, daily alarm, token caps, prompt caching with measured hit rate; the demo pre-generates AI output so visitors cost nothing.
- **Conventions** — `declare(strict_types=1)` everywhere, final classes, backed enums, conventional commits, branch per task.

---

## Getting started

Prerequisites: PHP 8.3, Composer, Node 20+, Docker.

```bash
git clone <repo-url> triagedesk && cd triagedesk

# 1. Backing services — PostgreSQL 16, Redis, Mailpit
docker compose up -d

# 2. Install, .env, key, migrate, build assets (one script)
composer setup

# 3. Run — app + queue worker + logs + Vite, concurrently
composer dev
```

The app serves on `http://localhost:8000`; outbound mail is caught by Mailpit at `http://localhost:8025`. AI features (from Sprint 2 on) need an `ANTHROPIC_API_KEY` in `.env` — everything else runs without one.

```bash
composer test   # the full local gate: pint --test → phpstan → pest
```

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
