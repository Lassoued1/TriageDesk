# TriageDesk — Software Requirements Specification

| | |
|---|---|
| **Project** | TriageDesk — AI-Assisted Customer-Support Helpdesk |
| **Version** | 0.7 — see §13 Change log |
| **Date** | 2026-07-18 |
| **Owner** | Ibrahim Lassoued |
| **Purpose** | Portfolio project — PHP × LLM engineering showcase |
| **Status** | Approved for development |

---

## 1. Introduction

### 1.1 Purpose

This document specifies the requirements for **TriageDesk**, a self-hosted customer-support helpdesk in which every incoming ticket is read, classified, prioritised and pre-answered by an LLM, while a human agent keeps control of every outgoing message.

It is the reference for development, testing and the definition of "done". It is written to be readable by both technical reviewers (recruiters, interviewers) and the developer building it.

### 1.2 Product scope

TriageDesk v1 covers: multi-channel ticket intake, an AI triage pipeline, an agent workspace with SLA tracking, AI-suggested replies grounded in a help-centre article base with human approval, and an analytics dashboard that measures the AI's actual usefulness (acceptance rate, cost per ticket).

TriageDesk v1 does **not** cover: multi-tenancy, live chat, auto-sent replies, CSAT surveys (see §11 — Out of scope).

### 1.3 Guiding principles (product invariants)

1. **AI assists, humans decide.** No message ever leaves the system without human approval.
2. **Intake never blocks.** A ticket is always persisted, even if every AI call fails.
3. **Every AI decision is auditable and measurable.** Model, tokens, cost, latency and confidence are stored per call; the dashboard shows whether the AI is actually helping.

These three invariants override any implementation convenience. They are restated for AI coding agents in the repository's `CLAUDE.md`.

### 1.4 Glossary

| Term | Meaning |
|---|---|
| FRT | First Response Time |
| HITL | Human-in-the-loop — an agent approves every AI output before it acts |
| RAG | Retrieval-Augmented Generation — grounding answers in retrieved documents |
| SLA | Service Level Agreement — response-time targets per priority |
| MoSCoW | Requirement priority: **MUST** / **SHOULD** / **COULD** |
| Acceptance rate | Share of AI drafts sent unedited or near-unedited (similarity ≥ 0.95) |
| Golden set | Fixed labelled dataset used to detect prompt-quality regressions |

### 1.5 Document pack

This specification is the master document. Detail lives in companion documents; nothing in them may contradict this file.

| Document | Contents |
|---|---|
| [`docs/TEST_PLAN.md`](./TEST_PLAN.md) | Verification & validation: test levels, FR→test traceability, test cases, golden set, quality gates, manual checklists |
| [`docs/DEPLOYMENT.md`](./DEPLOYMENT.md) | Environments, production topology, env-var matrix, CI/CD pipeline, backups, monitoring, runbooks, go-live checklist |
| [`docs/SPRINTS.md`](./SPRINTS.md) | Delivery plan: Sprint 0–4, ordered steps, estimates, deliverables, demo scripts, exit gates |
| [`CLAUDE.md`](../CLAUDE.md) (repo root) | Instructions for AI coding agents: invariants, conventions, commands, definition of done |
| [`.claude/agents/`](../.claude/agents/) | Specialised agent definitions (spec-compliance reviewer, QA test engineer) |
| [`docs/project-selection-drafts.md`](./project-selection-drafts.md) | Selection record — drafts A/B/C, B selected |
| [`docs/INDEX.md`](./INDEX.md) | Documentation map and reading order |

---

## 2. Product Overview

### 2.1 Vision

Small support teams triage by hand: reading, labelling, routing and typing near-identical answers all day. Fully automated reply bots are risky and distrusted. TriageDesk takes the position companies actually deploy: the AI does the reading and the drafting; the human does the judging and the sending.

### 2.2 Personas

| Persona | Role | Needs |
|---|---|---|
| **Léa** | Support agent | Open her queue and see tickets already labelled, prioritised and summarised; answer twice as fast with a solid draft to edit. |
| **Marco** | Support lead (Admin) | Configure categories, SLA targets and AI behaviour; see whether the AI is worth its cost. |
| **End customer** | Ticket author | Send an email or fill a form; get a correct answer, fast, in their own language. |
| **Recruiter / reviewer** | Guest | Open a live demo, click around seeded data, judge the engineering. |

### 2.3 Value proposition

- Tickets are triaged in seconds, not hours — with a manual-review queue for anything the AI is unsure about.
- Reply drafts are grounded in the team's own help-centre articles, cited, and always human-approved.
- The lead sees hard numbers: acceptance rate, SLA compliance, cost per ticket.

### 2.4 User stories

| ID | As a… | I want… | So that… | Covered by |
|---|---|---|---|---|
| US-1 | Agent (Léa) | every new ticket to arrive already labelled, prioritised and summarised | I start with judgment, not reading | FR-2.1–2.3, FR-3.1 |
| US-2 | Agent | a grounded reply draft in the customer's language, streamed into my editor | I answer in half the time and stay in control | FR-4.2–4.6 |
| US-3 | Agent | to see which tickets will breach SLA first | I always work on the right ticket | FR-3.3 |
| US-4 | Lead (Marco) | to change categories, SLA targets, thresholds and models without a redeploy | I can tune the system in production | FR-6.2 |
| US-5 | Lead | acceptance rate and cost per ticket on a dashboard | I know whether the AI is worth its money | FR-5.2, FR-5.3 |
| US-6 | Customer | my reply email to land in the same conversation | I never repeat myself | FR-1.1, FR-1.4 |
| US-7 | Customer (FR) | to write in French and get an answer in French | language is never a barrier | FR-2.1, FR-4.4 |
| US-8 | Recruiter | a read-only demo with realistic data | I can judge the project in five minutes | FR-6.4 |
| US-9 | Lead | uncertain AI classifications to be flagged, not guessed | I can trust what the AI does apply | FR-2.3 |

---

## 3. Functional Requirements

Requirements are numbered `FR-<module>.<n>` with MoSCoW priority. Every MUST requirement maps to at least one automated test case in [`TEST_PLAN.md`](./TEST_PLAN.md) §4 (traceability matrix).

### 3.1 Ticket intake

| ID | Priority | Requirement |
|---|---|---|
| FR-1.1 | MUST | Tickets can be created by **inbound email** via a provider webhook (Mailgun or Postmark), behind a driver interface so the provider is swappable. Sender, subject, body (text + HTML) and attachments are parsed. |
| FR-1.2 | MUST | Tickets can be created via a **public web form** (name, email, subject, message). |
| FR-1.3 | MUST | Tickets can be created via an authenticated **REST endpoint** (`POST /api/v1/tickets`). |
| FR-1.4 | MUST | **Threading**: a reply to an existing conversation (matched by `Message-ID`/`References` headers, fallback subject token) is appended to the existing ticket, not opened as a new one. |
| FR-1.5 | MUST | **Intake is AI-independent**: if triage fails or the AI provider is down, the ticket is still persisted — it keeps its intake status (`new`), carries no AI labels, and is flagged `needs_manual_triage` so it appears in the manual queue (S5). "Untriaged" denotes that flag, not a `status` value: triage state and workflow state are separate axes (§6.4). |
| FR-1.6 | SHOULD | Attachments (images, PDF, max 10 MB each) are stored and shown in the thread. |
| FR-1.7 | MUST | Public endpoints (form, webhook) are rate-limited and webhook signatures are verified. |

### 3.2 AI triage pipeline

| ID | Priority | Requirement |
|---|---|---|
| FR-2.1 | MUST | On ticket creation, a queued job computes: **category** (admin-configurable set), **priority** (P1–P4), **sentiment** (positive/neutral/negative), **language** (ISO 639-1), and a **one-line summary**. |
| FR-2.2 | MUST | Triage output is returned as **structured output against a strict JSON schema** (§4.3). Invalid output triggers exactly one retry; a second failure routes the ticket to the manual queue. |
| FR-2.3 | MUST | Each field carries a **confidence score** (0–1). If the minimum field confidence is below a configurable threshold (default 0.70), the ticket is flagged `needs_manual_triage` instead of silently guessing. |
| FR-2.4 | MUST | Every triage run stores: model ID, input/output tokens, cache-read tokens, latency, computed cost, raw response reference. |
| FR-2.5 | SHOULD | An agent can manually re-run triage on a ticket (e.g. after new messages arrive). |
| FR-2.6 | COULD | Auto-suggest tags from the existing tag vocabulary. |

### 3.3 Agent workspace

| ID | Priority | Requirement |
|---|---|---|
| FR-3.1 | MUST | **Kanban view** by status (`new → open → waiting → resolved → closed`) with drag-and-drop, and a **list view** with filters: category, priority, assignee, language, SLA state. |
| FR-3.2 | MUST | **Ticket detail**: full conversation thread, triage panel (labels + confidences), internal notes (never sent to the customer), activity log. |
| FR-3.3 | MUST | **SLA tracking**: per-priority first-response targets (admin-configurable); live countdown badges; overdue tickets visually escalated. |
| FR-3.4 | MUST | **Canned responses** insertable into the reply editor. |
| FR-3.5 | MUST | Assignment (assign/unassign/self-assign); all status and assignment changes are logged. |
| FR-3.6 | SHOULD | Keyboard-first navigation (j/k to move, enter to open, a to assign). |

### 3.4 Suggested replies — RAG + human-in-the-loop

| ID | Priority | Requirement |
|---|---|---|
| FR-4.1 | MUST | **Help-centre article base**: CRUD for markdown articles with a published flag; only published articles are used for grounding. |
| FR-4.2 | MUST | **Retrieval**: top-k (k = 4) relevant articles selected via Postgres full-text search over title + body, weighted; retrieval results logged per draft. |
| FR-4.3 | MUST | **Draft generation**: the reply is streamed token-by-token (SSE) into the agent's editor, grounded in the retrieved articles, with the articles used listed as citations under the draft. |
| FR-4.4 | MUST | The draft is written **in the ticket's language** (from triage), regardless of the articles' language. |
| FR-4.5 | MUST | **HITL**: the agent edits, approves and sends. The system never auto-sends. Sending delivers the email via the outbound provider and appends the message to the thread. |
| FR-4.6 | MUST | If no sufficiently relevant article is found, the draft is generated but flagged with an **"ungrounded — verify before sending"** banner. |
| FR-4.7 | MUST | For every sent reply, the original AI draft, the final sent text and a similarity score are stored (feeds the acceptance-rate metric, FR-5.2). |
| FR-4.8 | COULD | Tone presets (formal / friendly) as a prompt parameter. |

### 3.5 Analytics & reporting

| ID | Priority | Requirement |
|---|---|---|
| FR-5.1 | MUST | Operations dashboard: ticket volume by day/category/priority, median FRT and resolution time, SLA compliance %. |
| FR-5.2 | MUST | **AI dashboard**: acceptance rate (similarity ≥ 0.95 per FR-4.7), triage confidence distribution, manual-triage rate. |
| FR-5.3 | MUST | **Cost dashboard**: tokens and € per day, average cost per ticket, prompt-cache hit rate. |
| FR-5.4 | SHOULD | CSV export of tickets and metrics. |

### 3.6 Administration, auth & i18n

| ID | Priority | Requirement |
|---|---|---|
| FR-6.1 | MUST | Roles: **Admin**, **Agent**, **Guest** (read-only, demo only). Session auth for the UI, token auth (Sanctum) for the API; passwords hashed (Laravel defaults). |
| FR-6.2 | MUST | Admin-editable settings without redeploy: categories, SLA targets, confidence threshold, drafting model, classification model routing on/off, daily cost alarm. |
| FR-6.3 | MUST | UI available in **English and French** (i18n from day one; every user-facing string via translation keys, both locales maintained together). |
| FR-6.4 | SHOULD | **Demo mode**: seeded realistic dataset + read-only guest login, reset nightly — the portfolio entry point (§7.2). |

---

## 4. AI / LLM Design

### 4.1 Provider & SDK

- Official Anthropic PHP SDK: `anthropic-ai/sdk` (Composer), wrapped in a thin application service (`App\Ai\ClaudeGateway`) so all calls share logging, cost accounting and error handling, and tests can fake one seam. **No code outside `App\Ai` may call the SDK directly.**
- Errors handled through the SDK's typed exception chain (most-specific first): `RateLimitException` → queue backoff/retry; 5xx `InternalServerException` → retry; 4xx → fail fast to the manual queue. `stop_reason: "refusal"` also routes to the manual queue.

### 4.2 Model strategy

| Task | Default model | Optional routing |
|---|---|---|
| Reply drafting | `claude-opus-4-8` | — |
| Triage classification | `claude-opus-4-8` | `claude-haiku-4-5` (admin toggle) |

Routing classification to Haiku 4.5 (~$1/$5 per MTok vs $5/$25) is a **documented cost/quality trade-off**, off by default and measurable via the AI dashboard — the trade-off analysis itself is part of the portfolio story. Per-MTok prices (in USD) live in `config/ai.php`, never inline in code.

### 4.3 Structured outputs

Triage responses are constrained by a strict JSON schema (via the SDK's `outputConfig` / typed `StructuredOutputModel` class):

```json
{
  "category":  { "value": "billing", "confidence": 0.94 },
  "priority":  { "value": "P2",      "confidence": 0.81 },
  "sentiment": { "value": "negative","confidence": 0.97 },
  "language":  { "value": "fr",      "confidence": 0.99 },
  "summary":   "Customer double-charged on the June invoice, requests refund."
}
```

`category`, `priority` and `sentiment` are enums (categories injected from admin config); `additionalProperties: false`. The application never parses free text from the model.

### 4.4 Streaming

Reply drafts use the SDK's streaming API (`createStream`), relayed to the browser over SSE so the agent sees the draft build in real time (§6.6 for the event contract). The final message is persisted server-side once the stream completes.

### 4.5 Prompt caching

The prompt is assembled stable-first: frozen system prompt (support policy, tone rules, output contract) → published-article context → per-ticket content last. A `cacheControl` breakpoint sits at the end of the stable prefix. `cache_read_input_tokens` is logged per call and surfaced as the cache-hit-rate metric (FR-5.3).

### 4.6 Cost controls

- `maxTokens` caps: triage ≈ 1 000, drafts ≈ 2 000.
- Daily cost accumulator with an admin-configurable alarm threshold (FR-6.2); alarm surfaces as a dashboard banner + log event.
- Cost computed per call from usage fields and the per-MTok pricing in `config/ai.php`. **Pricing is stored in USD** (Anthropic's billing currency) and converted to euros with a fixed, documented `usd_eur_rate` in `config/ai.php` (carrying an "as of" date). The rate is a versioned config constant, not a live FX lookup, so cost computation stays deterministic and unit-testable; `cost_eur` and every euro figure on the cost dashboard (FR-5.3) and in the daily alarm (FR-6.2) derive from it. Changing the rate is a config edit, reviewed like any other; the drift a fixed rate accumulates against the market is an accepted trade-off for a demo cost dashboard.

### 4.7 Prompt management & regression

- Prompts are versioned in code (dedicated prompt classes, one per task), reviewed like any other code.
- A **golden set** of ~30 labelled tickets (mixed FR/EN, all categories) runs against the triage pipeline in CI, reporting classification accuracy and confidence calibration (full definition: TEST_PLAN.md §6). Non-blocking, but tracked — a prompt change that drops accuracy is visible in the PR.

### 4.8 Data & privacy posture

- API usage is not used for model training (Anthropic API policy); noted in the privacy page.
- Prompts carry the minimum needed: ticket text and published articles — no auth data, no unrelated customer history.

---

## 5. Non-Functional Requirements

Verification method for each NFR: TEST_PLAN.md §7.

| ID | Requirement |
|---|---|
| NFR-1 | **Performance**: intake → ticket visible < 2 s; triage completion p95 < 30 s; draft first token < 5 s. |
| NFR-2 | **Reliability**: all AI work on queues with exponential backoff (3 attempts); jobs idempotent (safe to retry); AI outage degrades to manual mode, never blocks intake (FR-1.5). |
| NFR-3 | **Security**: role-based authorization on every route; CSRF protection; rate-limited public endpoints; inbound-webhook signature verification; secrets only via environment (never committed). |
| NFR-4 | **GDPR**: configurable ticket retention with automated purge; anonymization routine for erasure requests; EU-region hosting for the demo. |
| NFR-5 | **Observability**: structured JSON logs; per-call AI usage log (§4.1); `/up` health endpoint; worker status and failed-job monitoring via Docker Compose and `queue:failed`. |
| NFR-6 | **Accessibility**: keyboard-navigable workspace, visible focus states, WCAG AA contrast in both light and dark themes. |
| NFR-7 | **Running cost**: live demo target < €10/month (caching + token caps + small VPS). |
| NFR-8 | **Code quality**: Larastan level 8, Laravel Pint (PSR-12), Pest coverage of all MUST flows, CI green required to merge. |

---

## 6. Architecture

### 6.1 System overview

```mermaid
flowchart LR
  subgraph Channels
    E[Email provider<br/>inbound webhook]
    W[Public web form]
    A[REST API client]
  end

  subgraph App["Laravel 12 application"]
    IN[Intake layer<br/>parser + threading]
    Q[(Redis queues<br/>queue:work)]
    TJ[TriageJob]
    DR[Draft service<br/>SSE streaming]
    UI[Agent workspace<br/>Livewire 3]
    AN[Analytics]
  end

  DB[(PostgreSQL)]
  CL[Claude API<br/>anthropic-ai/sdk]
  OUT[Outbound email<br/>provider]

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
  DR --> UI
  UI --> OUT
  UI --> DB
  AN --> DB
```

### 6.2 Data model (entity relationships)

```mermaid
erDiagram
  USERS ||--o{ TICKETS : "assigned to"
  TICKETS ||--|{ MESSAGES : contains
  MESSAGES ||--o{ ATTACHMENTS : carries
  TICKETS ||--o{ TRIAGE_RESULTS : "triaged by"
  TICKETS ||--o{ REPLY_DRAFTS : "drafted for"
  TICKETS }o--|| CATEGORIES : "classified as"
  TICKETS }o--|| SLA_POLICIES : "governed by"
  REPLY_DRAFTS }o--o{ ARTICLES : cites
  TRIAGE_RESULTS ||--|| AI_CALLS : "logged as"
  REPLY_DRAFTS ||--|| AI_CALLS : "logged as"
  TICKETS ||--o{ ACTIVITY_LOG : "audited in"
```

### 6.3 Key flows

1. **Intake**: webhook/form/API → parse → thread-match → persist ticket + message → dispatch `TriageJob` → respond 2xx immediately.
2. **Triage**: job builds prompt (cached prefix + ticket) → structured-output call → validate schema → store labels/confidences/usage → below threshold? flag manual → notify workspace.
3. **Draft & send**: agent clicks "Draft reply" → retrieval (top-4 articles) → streamed generation over SSE → agent edits → send → outbound email + thread append + draft/sent diff stored.

### 6.4 Data dictionary (core tables)

IDs are ULIDs; all tables have `created_at`/`updated_at` unless noted. Enums are PHP backed enums mirrored as Postgres check constraints.

| Table | Columns (key ones) |
|---|---|
| `users` | `name`, `email` (unique), `password`, `role` enum(`admin`,`agent`,`guest`), `locale` (`en`/`fr`) |
| `tickets` | `subject`, `status` enum(`new`,`open`,`waiting`,`resolved`,`closed`), `priority` enum(`P1`–`P4`, nullable until triage), `category_id` FK nullable, `assignee_id` FK nullable, `requester_name`, `requester_email`, `language` char(2) nullable, `sentiment` enum nullable, `summary` text nullable, `needs_manual_triage` bool default false, `sla_due_at`, `first_response_at`, `resolved_at`, `closed_at` |
| `messages` | `ticket_id` FK, `kind` enum(`customer`,`agent_reply`,`internal_note`), `author_id` FK nullable (null = customer), `from_email` nullable, `body_text`, `body_html` nullable, `message_id_header` nullable indexed, `in_reply_to` nullable |
| `attachments` | `message_id` FK, `filename`, `mime`, `size_bytes`, `path` (local disk/S3-compatible) |
| `triage_results` | `ticket_id` FK, `ai_call_id` FK, `category_value`+`category_confidence`, `priority_value`+`priority_confidence`, `sentiment_value`+`sentiment_confidence`, `language_value`+`language_confidence`, `summary`, `min_confidence`, `outcome` enum(`applied`,`low_confidence`,`invalid_output`,`failed`) |
| `reply_drafts` | `ticket_id` FK, `ai_call_id` FK, `draft_text`, `sent_text` nullable, `similarity` numeric(4,3) nullable, `grounded` bool, `sent_by` FK→`users` nullable, `sent_message_id` FK nullable |
| `draft_citations` | `reply_draft_id` FK, `article_id` FK, `rank`, `score` |
| `articles` | `title`, `slug` unique, `body_md`, `published` bool, `search_vector` tsvector (generated column, GIN index), `updated_by` FK |
| `categories` | `name`, `slug` unique, `active` bool |
| `canned_responses` | `title`, `body`, `locale` |
| `sla_policies` | `priority` enum unique, `first_response_minutes` int |
| `ai_calls` | `purpose` enum(`triage`,`draft`), `model`, `input_tokens`, `output_tokens`, `cache_read_tokens`, `cache_write_tokens`, `cost_eur` numeric(10,5), `latency_ms`, `status` enum(`ok`,`invalid_output`,`refusal`,`error`), `error_code` nullable |
| `activity_log` | `ticket_id` FK, `user_id` FK nullable, `event` string, `payload` jsonb |
| `settings` | `key` unique, `value` jsonb (categories list, thresholds, models, alarms) |

**Similarity** (in `reply_drafts`): normalised Levenshtein similarity `1 − distance / max(len)`, computed at send time. "Sent unedited" ⇔ similarity ≥ 0.95.

**HITL enforcement field** (`reply_drafts.sent_by`): the id of the agent who approved and sent the reply. It is `null` on an unsent draft and **NOT NULL once `sent_text` is set** — no customer-facing send can exist without it. This is the column the HITL-invariant test asserts on (invariant #1; TC-DRA-06). The matching `agent_reply` message's `author_id` mirrors it, so the thread is auditable back to the approving user.

### 6.5 API contracts

Authentication: UI uses sessions; API uses Sanctum bearer tokens. All responses JSON, errors follow `{ "error": { "code", "message" } }`.

**`POST /api/v1/tickets`** (token auth, rate-limited 60/min per token)

```json
// Request
{ "subject": "Double charge on June invoice",
  "message": "Hello, I was charged twice…",
  "requester": { "name": "Anna Muster", "email": "anna@example.com" } }
// 201 Response
{ "id": "01J9XKQ8…", "status": "new", "url": "https://…/tickets/01J9XKQ8…" }
// Errors: 401 unauthenticated · 422 validation · 429 rate-limited
```

**`POST /webhooks/inbound-email`** (signed; Postmark-style payload)

Fast-ack contract: verify signature → enqueue parse → return `200` in < 500 ms. Payload fields used: `FromFull`, `Subject`, `TextBody`, `HtmlBody`, `Headers[]` (`Message-ID`, `References`, `In-Reply-To`), `Attachments[]`. Invalid signature → `403`, logged.

**`POST /tickets/{id}/drafts`** (session auth) — responds `text/event-stream`:

```
event: delta      data: {"text":"Bonjour Madame Muster,"}
event: citations  data: {"articles":[{"id":"01J…","title":"Refund policy","score":0.82}]}
event: done       data: {"draft_id":"01J…","grounded":true}
event: error      data: {"code":"rate_limited","retryable":true}
```

**`POST /tickets/{id}/reply`** (session auth) — `{ "draft_id": "01J… | null", "body": "final text" }` → records the authenticated user as `sent_by` (the HITL approver, §6.4), sends the email, appends the thread message, stores similarity (FR-4.7). Guests receive `403`.

Other endpoints: `GET /api/v1/tickets/{id}` (ticket + thread), `POST /tickets/{id}/triage` (re-run, FR-2.5), `GET /up` (health).

### 6.6 Screen inventory

| # | Screen | Purpose | Main FRs |
|---|---|---|---|
| S1 | Login | Session auth, locale switch | FR-6.1, FR-6.3 |
| S2 | Kanban board | Status columns, drag-and-drop, SLA badges | FR-3.1, FR-3.3 |
| S3 | Ticket list | Filterable table, bulk view | FR-3.1 |
| S4 | Ticket detail | Thread, triage panel, notes, draft editor with SSE stream, citations, send | FR-3.2, FR-4.3–4.7 |
| S5 | Manual triage queue | Untriaged + low-confidence tickets | FR-1.5, FR-2.3 |
| S6 | Articles | List + markdown editor + publish toggle | FR-4.1 |
| S7 | Dashboards | Ops / AI / Cost tabs | FR-5.1–5.3 |
| S8 | Settings | Categories, SLA, AI models & thresholds, users, cost alarm | FR-6.2 |
| S9 | Public ticket form | Customer intake | FR-1.2 |
| S10 | Demo landing | Guest entry point ("Explore the demo") | FR-6.4 |

### 6.7 Permissions matrix

| Capability | Admin | Agent | Guest (demo) |
|---|---|---|---|
| View tickets & dashboards | ✅ | ✅ | ✅ (read-only) |
| Change status / assign | ✅ | ✅ | ❌ |
| Generate AI draft | ✅ | ✅ | ❌ (pre-generated drafts visible) |
| Send reply | ✅ | ✅ | ❌ |
| Manage articles & canned responses | ✅ | ✅ | ❌ |
| Manage settings, users, SLA, AI config | ✅ | ❌ | ❌ |
| Re-run triage | ✅ | ✅ | ❌ |

Enforced via Laravel policies; every route covered by an authorization test (TEST_PLAN §5, TC-SEC-01).

---

## 7. Tech Stack & Configuration

| Layer | Choice |
|---|---|
| Language / runtime | PHP 8.3 (`declare(strict_types=1)` everywhere) |
| Framework | Laravel 12 |
| UI | Livewire 3 + Tailwind CSS (light + dark) |
| Database | PostgreSQL 16 (incl. full-text retrieval) |
| Queues | Redis + Laravel queue workers |
| AI | Claude API via official `anthropic-ai/sdk` — Opus 4.8 default, optional Haiku 4.5 routing |
| Email in/out | Mailgun or Postmark (driver interface); SMTP fallback out |
| Testing | Pest 3, Larastan (level 8), Laravel Pint |
| CI/CD | GitHub Actions (details: DEPLOYMENT.md §5) |
| Deployment | Docker Compose on an EU VPS, Caddy TLS (details: DEPLOYMENT.md) |

### 7.1 Application configuration matrix

Full operational env-var table in DEPLOYMENT.md §4. Application-level settings:

| Env var | Default | Purpose |
|---|---|---|
| `ANTHROPIC_API_KEY` | — (required) | Claude API key |
| `TRIAGEDESK_DRAFT_MODEL` | `claude-opus-4-8` | Drafting model |
| `TRIAGEDESK_TRIAGE_MODEL` | `claude-opus-4-8` | Classification model (admin can switch to `claude-haiku-4-5`) |
| `TRIAGEDESK_CONFIDENCE_THRESHOLD` | `0.70` | Manual-queue threshold (admin-overridable in settings) |
| `TRIAGEDESK_DAILY_COST_ALARM_EUR` | `1` | Daily AI-cost alarm. Sized as a tripwire: normal demo spend is ≈ €0.03–0.10/day (§13, pre-generated AI output), so €1/day fires at ~10× normal to catch a runaway loop while tolerating a golden-run day, and stays well under the NFR-7 monthly cap. |
| `TRIAGEDESK_RETENTION_DAYS` | `365` | Ticket retention before purge (NFR-4) |
| `INBOUND_WEBHOOK_SECRET` | — (required) | Inbound email signature verification |
| `TRIAGEDESK_DEMO_MODE` | `false` | Enables guest login + nightly reset |

Runtime-tunable settings (FR-6.2) live in the `settings` table and override config defaults.

### 7.2 Demo & seed specification (FR-6.4)

- Seeder generates **~120 tickets over a simulated 30 days**: category mix (billing 30 %, technical 30 %, account 20 %, other 20 %), languages ≈ 60 % FR / 40 % EN, sentiment skewed neutral/negative, a few SLA breaches, ~15 published articles, 3 agent users + 1 admin + 1 guest.
- Pre-computed triage results and a handful of pre-generated drafts so the demo shows AI output **without spending tokens per visitor**.
- `php artisan demo:reset` restores the seeded state; scheduled nightly when `TRIAGEDESK_DEMO_MODE=true`.

---

## 8. Verification & Validation (summary)

The complete plan — test levels, FR→test traceability matrix, written test cases, golden-set definition, NFR verification methods, manual checklists and quality gates — is [`TEST_PLAN.md`](./TEST_PLAN.md). Summary of the gates:

1. **Static**: Pint clean, Larastan level 8, no `dd()`/`dump()` in committed code.
2. **Automated**: Pest unit + feature suites green; every MUST FR traced to ≥ 1 test; contract tests for the triage schema; all AI calls mocked at the `ClaudeGateway` seam.
3. **AI regression**: golden-set accuracy report generated in CI on every PR (non-blocking, reviewed).
4. **Manual**: per-sprint verification checklist executed before the sprint demo (TEST_PLAN §8).
5. **Release**: go-live checklist in DEPLOYMENT.md §8 passed before the demo URL is shared.

---

## 9. Delivery Plan (summary)

Delivery runs as **Sprint 0 (setup) + four one-week sprints (S1–S4)** mapped to milestones M1–M4. The detailed plan — ordered steps, hour estimates, deliverables, demo scripts, exit gates and cut lists — is [`SPRINTS.md`](./SPRINTS.md).

| Sprint | Milestone | Outcome |
|---|---|---|
| S0 | Walking skeleton | Repo, CI, Docker, empty app deployed to the VPS over HTTPS |
| S1 | M1 — Ticketing core | Intake ×3 channels, threading, kanban, detail, roles |
| S2 | M2 — Triage pipeline | Structured triage, confidence routing, AI call log, settings |
| S3 | M3 — Drafts + HITL | Articles, retrieval, streamed cited drafts, send flow |
| S4 | M4 — Analytics & launch | Dashboards, SLA, i18n, demo mode, hardening, README |

---

## 10. Risks & Mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Email parsing edge cases (encodings, HTML soup, threading) | Broken intake | Provider-parsed inbound payloads; fixture corpus of real-world emails in tests |
| LLM cost drift | Demo budget blown | Token caps, prompt caching, optional Haiku routing, daily alarm (§4.6); demo uses pre-generated AI output (§7.2) |
| Hallucinated reply content | Wrong info sent to customer | Grounding + citations + ungrounded banner + HITL — a human approves every send |
| Scope creep | Never ships | MoSCoW discipline; per-sprint cut lists (SPRINTS.md); v2 list (§11) as pressure valve |
| SDK / API surface changes | Rework | SDK version pinned; all calls behind the `ClaudeGateway` seam |
| Solo-developer schedule slip | Late delivery | Sprints sized at ~12 h with explicit COULD cut lists; S0 walking skeleton de-risks deploy early |

---

## 11. Out of Scope (v1) → v2 Roadmap

- Multi-tenant workspaces
- Embeddings + pgvector retrieval upgrade (replacing full-text)
- Auto-send for high-confidence FAQ matches (with kill-switch)
- Live-chat channel, CSAT surveys
- SSO / OIDC login
- Outgoing webhooks / integrations (Slack notifications)

---

## 12. Success Criteria (portfolio definition of done)

1. **Live demo** reachable by URL, seeded with realistic data, guest read-only login.
2. **README** with the architecture diagram, screenshots, and a 10-line "how the AI works" section.
3. **Visible AI honesty**: the dashboard shows real acceptance rate and cost — the project measures its own usefulness.
4. **Clean codebase**: CI green, Larastan level 8, Pest suite covering every MUST requirement.
5. A reviewer can go from README to running local instance with `docker compose up` and one seed command.

---

## 13. Change Log

| Version | Date | Changes |
|---|---|---|
| 0.1 | 2026-07-18 | Initial specification approved after draft selection (B over A/C). |
| 0.2 | 2026-07-18 | Full pack: user stories, product invariants, data dictionary, API contracts, screen inventory, permissions matrix, configuration matrix, demo/seed spec; verification and delivery detail moved to TEST_PLAN.md and SPRINTS.md; agent files added (CLAUDE.md, `.claude/agents/`). |
| 0.3 | 2026-07-18 | Data-dictionary correction: `reply_drafts.sent_by` added as the named HITL-enforcement field (invariant #1 / TC-DRA-06 previously referenced an undefined column). AI cost design (§4.2/§4.6): per-MTok prices declared in USD, converted to euros via a fixed, documented `usd_eur_rate` in `config/ai.php` — pins the basis of `cost_eur`, the cost dashboard, and the daily alarm. Companion parent-document references bumped to v0.3. |
| 0.4 | 2026-07-20 | Cross-document consistency pass. **Cost alarm (§7.1):** `TRIAGEDESK_DAILY_COST_ALARM_EUR` default lowered 5 → 1 so the NFR-7 safety alarm is operative against actual demo spend (≈ €0.03–0.10/day). **Golden-set cadence:** resolved the SPRINTS cut-list vs TEST_PLAN §6 / DEPLOYMENT §5 contradiction in favour of keeping the weekly cron (negligible cost, part of the AI-regression story); SPRINTS cut-list and `CLAUDE.md` corrected to match. **Prod topology (DEPLOYMENT §2):** added the `APP → Claude API` edge (streamed drafts are generated synchronously by the app container, not only by Horizon). **Estimate:** Sprint 0 corrected ~6 h → ~6.5 h (sum of its steps). Model IDs verified against the Anthropic reference: drafting/triage `claude-opus-4-8`, optional routing `claude-haiku-4-5` (bare alias — no date suffix); prices $5/$25 and $1/$5 per MTok confirmed. Companion parent-document references bumped to v0.4. |
| 0.5 | 2026-08-03 | **FR-1.5 wording correction:** "persisted with status `untriaged`" described a `status` value that does not exist — `TicketStatus` is `new`/`open`/`waiting`/`resolved`/`closed` (§6.4). Restated in terms of the field that does carry it: the ticket keeps status `new` and is flagged `needs_manual_triage`, which is what the manual queue (S5) lists. Triage state and workflow state stay separate axes, so a ticket can be worked on while still awaiting triage. TEST_PLAN TC-INT-07 and the S2 demo script corrected to match; no behaviour change (the implementation already worked this way). |
| 0.6 | 2026-08-03 | **Golden-set format (TEST_PLAN §6):** the documented key list had no way to mark the three deliberately ambiguous items, yet the same section requires checking that those items return a minimum confidence below the threshold — the calibration check was unrunnable as written. Format extended with an optional `"ambiguous": true` flag, which `ai:golden-run` uses for that check. Additive: existing keys unchanged. |
| 0.7 | 2026-10-20 | Production uses the existing Laravel queue worker instead of adding Horizon; operational queue monitoring uses Compose status/logs and `queue:failed`. App and web images share one asset build; attachments persist in a shared volume. Release automation and consistent database/attachment backups are described in DEPLOYMENT.md. Product invariants are unchanged. Companion parent-document references bumped to v0.7. |

> **Versioning note (2026-07-20).** The pack uses a **0.x pre-release scheme** until the product ships (`v1.0.0` release tag = end of Sprint 4, DEPLOYMENT §3). Earlier entries were renumbered accordingly (1.0→0.1, 2.0→0.2, 2.1→0.3, 2.2→0.4); their content is unchanged.
