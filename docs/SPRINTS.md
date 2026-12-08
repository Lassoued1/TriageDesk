# TriageDesk — Sprint & Delivery Plan

| | |
|---|---|
| **Version** | 0.1 · 2026-07-18 |
| **Parent document** | [`SPECIFICATION.md`](./SPECIFICATION.md) v0.7 |
| **Cadence** | Sprint 0 (setup, ~6.5 h) + 4 sprints × 1 week (~12 h part-time each) |
| **Team** | Solo developer + Claude Code as pair (see `CLAUDE.md` and `.claude/agents/`) |

---

## 1. Method

- **Board**: GitHub Projects, one column per state (`Backlog → Sprint → In progress → Verify → Done`). Every task carries its FR reference(s).
- **Ceremonies (lightweight)**: sprint planning 30 min (pick tasks, confirm cut list) · mid-sprint check (am I on the critical path?) · sprint review = run the demo script · retro = 3 lines logged in §8 of this file.
- **Estimates** include writing the tests (a task is not done without them — see DoD). A ~20 % buffer is built into each sprint via the cut list: if time runs out, cut-list items move to the next sprint or to v2, MUST items never do.
- **Definition of Ready**: task has FR refs, acceptance test named, and fits in ≤ 3 h.
- **Definition of Done**: code + tests green locally · Pint/Larastan clean · translations EN & FR added · merged via PR with CI green · demo-able.

## 2. Sprint 0 — Walking skeleton (setup, ~6.5 h)

**Goal:** everything risky about infrastructure is de-risked before feature work: repo, CI, Docker, and a deployed HTTPS "hello" page on the VPS.

| # | Step | Est. | Output |
|---|---|---|---|
| 0.1 | Init repo (`triagedesk`), MIT license, `.gitignore`, README skeleton; commit `CLAUDE.md` + `.claude/agents/` + this docs pack | 0.5 h | Repo with docs |
| 0.2 | Scaffold Laravel 12 + Livewire starter; `declare(strict_types=1)` template; Pint config | 1 h | App boots locally |
| 0.3 | Wire Pest 3 + Larastan level 8 + arch tests TC-ARC-01/02/03 | 1 h | `composer test` green |
| 0.4 | Docker: dev compose (postgres 16, redis, mailpit) + multi-stage Dockerfile + `compose.prod.yml` | 1.5 h | `docker compose up` serves the app |
| 0.5 | GitHub Actions `quality` stage (pint → stan → pest → gitleaks) | 1 h | CI green badge |
| 0.6 | Provision VPS (ufw, SSH-keys-only, fail2ban, Docker) + Caddy TLS + first manual deploy | 1.5 h | `https://…` serves the skeleton |

**Deliverables:** public repo, green CI, live HTTPS skeleton, agent files active.
**Exit gate:** CI green · TLS A-grade · `docker compose up` from README works on a clean machine.

## 3. Sprint 1 — Ticketing core (M1, ~12 h)

**Goal:** the helpdesk works end-to-end **without any AI**: tickets in via three channels, threaded, managed on a kanban.

| # | Task | FR | Est. |
|---|---|---|---|
| 1.1 | Migrations, models, enums, factories: users, tickets, messages, attachments, categories, sla_policies, canned_responses, activity_log, settings | §6.4 | 2 h |
| 1.2 | Auth, roles, policies, login screen (S1) | FR-6.1 | 1 h |
| 1.3 | Inbound webhook: signature check, parser, fixture corpus (15 emails) | FR-1.1, 1.7 | 2 h |
| 1.4 | Threading matcher (headers → fallback subject token) | FR-1.4 | 1 h |
| 1.5 | Public form + rate limit + honeypot (S9) | FR-1.2, 1.7 | 1 h |
| 1.6 | API endpoint + Sanctum tokens (`POST /api/v1/tickets`) | FR-1.3 | 1 h |
| 1.7 | Kanban board with drag-and-drop (S2) + list view filters (S3) | FR-3.1 | 2 h |
| 1.8 | Ticket detail: thread, internal notes, activity log, assignment (S4 partial) | FR-3.2, 3.5 | 1.5 h |
| 1.9 | Close test gaps, run manual checklist S1, sprint demo | — | 0.5 h |

**Ordered steps:** data layer (1.1) → auth (1.2) → intake channels (1.3–1.6) → workspace (1.7–1.8) → verify (1.9). Intake before UI so the board fills with real fixture data.

**Deliverables:** three working intake channels, threading, kanban + detail, roles enforced, `attachments` stored (FR-1.6).
**Demo script:** `curl` the webhook fixture → ticket appears on the board · reply fixture threads into it · create one via form and one via API · drag across columns · agent blocked from settings.
**Exit gate (TEST_PLAN):** TC-INT-01…06, TC-INT-08, TC-SEC-01 (roles subset), TC-SEC-02/03, TC-WSP-01/02/03/06 green + checklist S1 logged.
**Cut list:** list-view filter combinations beyond category/priority · attachment previews (keep download links).

## 4. Sprint 2 — AI triage pipeline (M2, ~12 h)

**Goal:** every new ticket is labelled by Claude within seconds — with strict schemas, confidence routing, full cost logging, and graceful failure.

| # | Task | FR | Est. |
|---|---|---|---|
| 2.1 | `ClaudeGateway` interface + SDK implementation + `FakeClaudeGateway` (all failure modes) | §4.1 | 2 h |
| 2.2 | `config/ai.php` (models, prices, caps) + `ai_calls` logging | FR-2.4 | 1 h |
| 2.3 | Triage prompt class + strict schema (`StructuredOutputModel`) + prompt caching | FR-2.1, §4.3/4.5 | 1.5 h |
| 2.4 | `TriageJob`: retries/backoff, invalid-output retry-once, error branches | FR-2.2, NFR-2 | 2 h |
| 2.5 | Confidence threshold routing + manual triage queue screen (S5) | FR-2.3, FR-1.5 | 1.5 h |
| 2.6 | Settings page (S8): categories, threshold, model toggle, cost alarm | FR-6.2 | 2 h |
| 2.7 | Golden set fixtures (30 items) + `ai:golden-run` + CI workflow (`workflow_dispatch` + weekly cron) | §4.7 | 1.5 h |
| 2.8 | Re-run triage action + tests, checklist S2, demo | FR-2.5 | 0.5 h |

**Ordered steps:** gateway first (2.1–2.2) so everything downstream is testable against the fake; then prompt/schema (2.3), job (2.4), routing (2.5), admin (2.6), regression harness (2.7).

**Deliverables:** live triage on real tickets, manual queue, runtime settings, golden-set harness, first golden report.
**Demo script:** new email → labels + confidences appear on the card · unplug the fake (simulate outage) → ticket still lands unlabelled and flagged `needs_manual_triage` · set threshold 0.99 in S8 → next ticket routes to the manual queue · show `ai_calls` cost rows.
**Exit gate:** TC-TRI-01…06, TC-INT-07, TC-ADM-01 green · one golden run executed and report committed · checklist S2 logged.
**Cut list:** FR-2.6 tag suggestions. (The golden-set weekly cron stays — it is fully specified in TEST_PLAN §6 and DEPLOYMENT §5, costs ≈ €0.40/month, and is a deliberate part of the AI-regression story; do not cut it.)

## 5. Sprint 3 — Grounded drafts + human-in-the-loop (M3, ~12 h)

**Goal:** the agent gets a streamed, cited, language-matched draft and sends it after review — the product's signature moment.

| # | Task | FR | Est. |
|---|---|---|---|
| 3.1 | Articles CRUD (S6): markdown editor, publish flag, tsvector generated column | FR-4.1 | 2 h |
| 3.2 | Retrieval service: weighted FTS top-4 + logging as citations | FR-4.2 | 1.5 h |
| 3.3 | Draft prompt class + gateway streaming method | §4.4 | 1.5 h |
| 3.4 | SSE endpoint + editor UI with live stream + citations panel (S4 complete) | FR-4.3 | 2.5 h |
| 3.5 | Language rule + ungrounded banner | FR-4.4, 4.6 | 1 h |
| 3.6 | Send flow: outbound mail, thread append, similarity computation + storage | FR-4.5, 4.7 | 2 h |
| 3.7 | Canned responses insert | FR-3.4 | 0.5 h |
| 3.8 | Tests, checklist S3, demo | — | 1 h |

**Ordered steps:** grounding corpus first (3.1–3.2), then generation (3.3–3.5), then the send loop (3.6) — the HITL invariant test (TC-DRA-06) lands the same day as 3.6.

**Deliverables:** article base, streamed cited drafts, French-in→French-out, complete send loop with acceptance data.
**Demo script:** open a French ticket → « Draft reply » → draft streams in French citing two English articles → edit one sentence → send → Mailpit shows the email → thread updated → similarity < 0.95 stored.
**Exit gate:** TC-DRA-01…08, TC-WSP-05 green + checklist S3 logged.
**Cut list:** FR-4.8 tone presets · citation click-through highlighting (keep the list).

## 6. Sprint 4 — Analytics, i18n, demo mode, launch (M4, ~12 h)

**Goal:** the project measures itself, speaks EN/FR, and goes live as a portfolio demo.

| # | Task | FR | Est. |
|---|---|---|---|
| 4.1 | SLA policies + due-at computation + countdown badges | FR-3.3 | 1.5 h |
| 4.2 | Dashboards (S7): Ops, AI (acceptance rate), Cost (cache-hit, €/day) | FR-5.1–5.3 | 3 h |
| 4.3 | CSV export | FR-5.4 | 0.5 h |
| 4.4 | i18n pass: every string keyed, EN + FR, key-parity test | FR-6.3 | 1.5 h |
| 4.5 | Demo mode: seeder (SPEC §7.2), guest role, `demo:reset`, landing (S10) | FR-6.4 | 2 h |
| 4.6 | GDPR: `tickets:purge`, `gdpr:anonymize`, privacy page | NFR-4 | 1 h |
| 4.7 | Launch: backups + monitoring + go-live checklist (DEPLOYMENT §8) + tag `v1.0.0` | — | 1.5 h |
| 4.8 | README (architecture diagram, screenshots, GIF, "how the AI works") + final smoke | — | 1 h |

**Ordered steps:** SLA + dashboards on seeded data (4.1–4.3) → i18n sweep (4.4) → demo mode (4.5) → compliance (4.6) → launch (4.7–4.8).

**Deliverables:** three dashboards, bilingual UI, public demo URL with guest access, GDPR commands, tagged `v1.0.0`, portfolio-ready README.
**Demo script:** the go-live smoke (DEPLOYMENT §8.3) run on the live URL, plus: switch locale, browse as guest, show acceptance rate & cost on real data, run `demo:reset`.
**Exit gate = release gate:** TC-ANA-01…04, TC-ADM-02/03, TC-WSP-04, TC-GDPR-01/02 green · manual checklist S4 (incl. Lighthouse ≥ 90, NFR-1 stopwatch protocol) · go-live checklist fully ticked.
**Cut list:** FR-3.6 keyboard navigation · FR-5.4 CSV export (SHOULD) · GIF in README (screenshots suffice).

## 7. Deliverables summary

| Sprint | Key deliverable | Proof |
|---|---|---|
| S0 | Live HTTPS skeleton + green CI | URL + badge |
| S1 | AI-free helpdesk (3 channels, threading, kanban) | Demo script S1 |
| S2 | Structured triage + manual queue + settings + golden harness | Demo script S2 + golden report |
| S3 | Streamed cited drafts + HITL send loop | Demo script S3 |
| S4 | Dashboards, EN/FR, demo mode, `v1.0.0` live | Public demo URL + README |

## 8. Retro log

> Filled in at the end of each sprint — keep 3 lines each: what worked / what didn't / one change for next sprint. Manual-checklist results (TEST_PLAN §8) are logged here too.

- **S4 —** _Code-complete (405 tests / 1291 assertions green; Pint + Larastan clean). Exit gate **open** — see the checklist below._
  - **Checklist S4 (TEST_PLAN §8), verified 2026-08-11:**
    - Dashboards match the seeded data ✅ — three figures pointed against raw SQL: median FRT 33.0 min, SLA compliance 80.7 % (96 settled of 119), total spend €0.53910; category mix 37/36/24/24 against the §7.2 target of 30/30/20/20.
      - **Correction (2026-09-20):** that ✅ held on the `demo:reset` path only, which seeds `DemoSeeder` directly. The documented onboarding path, `migrate:fresh --seed`, goes through `DatabaseSeeder`, whose scaffold trait `WithoutModelEvents` silenced the `TicketObserver` that computes `sla_due_at`: 0 of 121 tickets got a deadline and the SLA tile read "—". Fixed in `7ea347f`, and guarded by `SeederEntryPointTest`, the only test that seeds through `DatabaseSeeder`. The 80.7 % above predates the fix. **Re-checked 2026-12-08** in raw SQL on a `migrate:fresh --seed` database: 120 of 121 tickets carry a deadline, SLA compliance 77.5 % (93 met, 27 breached, 120 settled). The demo schedule is built relative to the moment of seeding — today's office hours that have not happened yet are pulled into the last few minutes, and replies that would land in the future are left unwritten — so the figures move with when the seed runs; this one ran just after midnight. The exact gap to August's figure has not been traced.
    - SLA badge counts down ✅ — measured in a real browser: "Due in 1 h 24 min" → "1 h 23 min" after 70 s. (A 35 s check is inconclusive: the floored minute need not change.)
    - `demo:reset` restores the seeded counts ✅ — TC-ADM-03, plus repeated by hand.
    - Locale switch flips the whole UI ⏳ — automated evidence only (`LocaleTest`, and `NoRawTranslationKeyTest` across ten screens). **Awaiting the human walkthrough §8 intends.**
    - Guest browses with every mutating control gone ⏳ — automated evidence only (TC-ADM-03 refuses every write route; the guest screenshots show the controls absent). **Awaiting the human walkthrough.**
    - Lighthouse a11y ≥ 90 ✅ — **100 on all five audited screens** (login, contact form, S2 board, S4 ticket detail, S7 dashboards), re-runnable with `node ops/a11y.mjs`. The first run scored 96 on the ticket detail: muted text at `text-gray-400` on white gives a 2.6:1 ratio at 12 px, against the 4.5:1 AA floor NFR-6 asks for. Eighteen light-mode and twelve dark-mode occurrences of the same pattern — empty states and secondary labels across eight screens — were raised a step in both themes. Lighthouse only audits the light theme; the dark variants were as bad and are fixed too.
    - NFR-1 stopwatch protocol ❌ — **needs a deployed instance, which does not exist yet.**
  - **Ordering note:** the stopwatch item asks for the deployed instance, while DEPLOYMENT §8.2 starts the deploy *with* the tag. The gate cannot be green before tagging as written. Read the tag as marking the code and the deployed-instance items as belonging to the go-live checklist that follows it, logged in DEPLOYMENT §14.
- **S0 —** _pending_
- **S1 —** _Done (109 tests / 376 assertions green on Postgres; Pint + Larastan clean)._
  - **Worked:** DB-less unit tests (parser, thread matcher, permission matrix) gave instant local signal; three intake channels share one persistence path (`InboundEmailIntake`) and status/assignment changes share `TicketWorkflow`, so auditing (FR-3.5) is guaranteed in one place.
  - **Didn't:** working without a local database early hid feature-test defects (test webhook header signing, `jsonb` key ordering) until CI — several avoidable round-trips.
  - **Change:** local Docker Postgres up + full `pest` run before every push, adopted mid-sprint; trunk-based on `main` (no more stacked branches).
  - **Checklist S1 (TEST_PLAN §8):** email/form/API intake → all persist as `new` ✅ · reply threads in (TC-INT-05/06) ✅ · kanban drag persists + logs (TC-WSP-01/06) ✅ · activity log filled ✅ · attachments stored + capped (TC-INT-08) ✅ · _agent-cannot-open-settings: deferred — the Settings screen lands in S2 (task 2.6); the `ManageSettings` capability is already enforced and covered by TC-SEC-01._
- **S2 —** _Done (197 tests / 721 assertions green on Postgres; Pint + Larastan clean). Golden run: macro accuracy 91.7 %, category 93.3 %, priority 80.0 %, €0.125 for 30 items — report in `docs/golden-reports/2026-08-06.md`._
  - **Worked:** decorating the gateway rather than calling the logger from each caller made "every AI call is logged" (invariant #3, FR-2.4) structurally true — the fake gets the same treatment as the SDK, which is what made TC-TRI-05 and the re-run audit testable at all. Keeping scoring (`GoldenScore`) and cost (`CostCalculator`) as pure classes let the regression harness and the euro maths be tested without spending a token.
  - **Didn't:** three defects only surfaced because a tool caught them, not because a test did — `env()` read outside `config/` would have silently disabled the golden-run guard under a cached config, the model env vars read `AI_*` instead of the documented `TRIAGEDESK_*` (so they did nothing), and dispatching triage from intake broke a Sprint 1 test that had been passing by luck, with no fake bound. Nothing outside `App\Ai` had been stopping a test from reaching the live API.
  - **Change:** `Tests\TestCase` now binds an unscripted `FakeClaudeGateway` by default, so an unexpected AI call fails loudly instead of going to the network (TEST_PLAN §3.3 rule 2 is now enforced, not merely intended).
  - **Checklist S2 (TEST_PLAN §8):** kill the key → ticket still created unlabelled + `needs_manual_triage` ✅ (TC-INT-07) · threshold to 0.99 → everything routes manual ✅ (TC-TRI-04 + the S8 screen, TC-ADM-01) · new ticket labelled in ~5 s locally ✅ · `ai_calls` cost > 0 ✅ (€0.00999 on the first live call).
  - **Exit-gate status: closed.** TC-TRI-01…06 ✅ · TC-INT-07 ✅ · TC-ADM-01 ✅ · golden run executed and report committed ✅. Confidence calibration is monotonic (50 % / 83 % / 86 % / 98.7 % across buckets), which is what justifies the 0.70 threshold rather than leaving it arbitrary. Priority is the weakest field — 6 of 10 misses, all off by one rank — and some golden labels are themselves debatable (g30, a 200-seat quote request, was labelled `other` but classified `billing`). Per TEST_PLAN §6 the expected labels stay unchanged until a later run confirms the pattern.
- **S3 —** _Done (287 tests / 1014 assertions green on Postgres; Pint + Larastan clean). Checklist S3 executed 2026-08-09 — all six items green._
  - **Worked:** putting streaming behind the same `ClaudeGateway` seam as structured calls, with a callback rather than a generator, made "every AI call is logged" hold for drafts too — the SSE endpoint cannot bypass `ai_calls` even if a consumer stops reading. Reading the installed PHP SDK before writing `createStream()` cost twenty minutes and produced working code first time, against the day lost to the schema-keyword guess in S2.
  - **Didn't:** two defects reached the tests rather than being designed out. `latest()` on `created_at` alone is not a total order, so "the newest customer message" was arbitrary whenever several shared a second — present in both `DraftPrompt` and the 3.2 retriever, and hidden there by a test that set timestamps by hand. And PHP's `levenshtein()` returns `-1` past 255 bytes: real replies exceed that, so the acceptance metric would have been silently wrong for every draft worth measuring.
  - **Change:** ULIDs now break the tie on every "latest" query (`->latest()->latest('id')`), since they are monotonic and `created_at` is not unique.
  - **Known limit (recorded, not a defect):** full-text retrieval only bridges languages on shared vocabulary. A French ticket phrased entirely in French retrieves nothing from an English corpus — "facture" and "invoice" share no lexeme. The reply is still French, just ungrounded, and a test pins that behaviour. The §8 demo therefore leans on the terms a real customer writes anyway (SEPA, IBAN, PDF); the general fix is the pgvector upgrade (§12), not a prompt change. Prompt caching is also inert at current prompt sizes: the provider's minimum cacheable prefix is ~1k tokens on the Opus tier and our system prompts are far shorter, so the cache-hit metric (FR-5.3) will legitimately read 0 %.
  - **Checklist S3 (TEST_PLAN §8, executed 2026-08-09 on the seeded demo):** draft streams visibly ✅ · citations listed ✅ · FR ticket → FR draft from two English articles ✅ · both cited articles unpublished → re-draft → ungrounded banner ✅ · send → Mailpit shows the email ✅ · edited send stores similarity < 0.95 ✅.
  - **Exit-gate status: closed.** TC-DRA-01…08 ✅ · TC-WSP-05 ✅ · checklist S3 ✅. The HITL invariant is now held at three levels rather than one — architecture (only the send controller may construct `CustomerReply` or touch the `Mail` facade), behaviour (intake and triage run for real and send nothing), and a database check constraint that also refuses to *blank* an approver on an already-sent draft. That last case was the gap in the 3.2 constraint: never recording an approver and erasing one afterwards are the same violation.
