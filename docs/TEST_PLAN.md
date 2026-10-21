# TriageDesk — Test & Verification Plan

| | |
|---|---|
| **Version** | 0.2 · 2026-08-03 |
| **Parent document** | [`SPECIFICATION.md`](./SPECIFICATION.md) v0.6 |
| **Scope** | All verification activities: automated tests, AI regression, manual checks, quality gates |

---

## 1. Strategy

Three rules drive the whole plan:

1. **Every MUST requirement is traced to at least one automated test** (§4). A requirement without a test is treated as not implemented.
2. **No test ever calls the live Claude API.** All AI behaviour is faked at the `App\Ai\ClaudeGateway` seam (§3.3). The only exception is the golden-set job (§6), which runs in CI on demand — never on developer machines by accident.
3. **Gates are non-negotiable** (§2). A red gate blocks merge, sprint exit, or release respectively.

## 2. Quality gates

| Gate | When | Criteria |
|---|---|---|
| **Merge gate** | Every PR | Pint clean · Larastan level 8 · full Pest suite green · new/changed MUST behaviour covered by tests |
| **Sprint exit gate** | End of each sprint | Merge gate + the sprint's manual checklist (§8) executed and logged in SPRINTS.md · no open S1/S2 defect (§9) |
| **Release gate** | Before sharing the demo URL | Sprint gates 1–4 passed + go-live checklist (DEPLOYMENT.md §8) + golden-set report reviewed |

## 3. Test levels & tooling

### 3.1 Static analysis

- **Laravel Pint** (PSR-12) — `vendor/bin/pint --test` in CI.
- **Larastan level 8** — `vendor/bin/phpstan analyse`.
- **Architecture tests (Pest arch)**:
  - `TC-ARC-01` — nothing outside `App\Ai` references the `Anthropic\` namespace (protects the gateway seam, SPEC §4.1).
  - `TC-ARC-02` — all PHP files declare `strict_types=1`.
  - `TC-ARC-03` — no usage of `dd()`, `dump()`, `ray()` in `app/`.

### 3.2 Automated test levels (Pest 3)

| Level | Target | Conventions |
|---|---|---|
| **Unit** | Parsers, threading matcher, confidence logic, retrieval ranking, similarity scoring, cost computation | Pure, no DB where possible |
| **Feature** | HTTP endpoints, Livewire components, jobs, policies — full flows against a test Postgres | `RefreshDatabase`; queues faked or run sync per test intent |
| **Contract** | Triage JSON schema handling: valid / invalid-then-retry / twice-invalid | Fixtures under `tests/Fixtures/ai/` |
| **E2E smoke** (COULD) | One Dusk run: email in → triaged → drafted → sent | Only on demand, not in the merge gate |

Naming convention: feature tests reference the requirement — e.g. `it('appends a reply email to the existing ticket (FR-1.4)')`. Coverage target: ≥ 80 % lines on `app/`, and 100 % of the test cases in §4 implemented.

### 3.3 Faking the AI seam

- `ClaudeGateway` is an interface; tests bind `FakeClaudeGateway`.
- The fake supports: canned structured-output responses, invalid-JSON responses, streamed chunk sequences, typed failures (`RateLimitException`, 5xx, refusal) — so every branch of SPEC §4.1 error handling is testable.
- Email providers are faked with `Http::fake()` (inbound fixtures) and `Mail::fake()` (outbound assertions).
- A fixture corpus of ~15 real-world-shaped inbound emails (encodings, HTML-only bodies, missing headers, forwarded mails) lives in `tests/Fixtures/inbound/`.

## 4. Traceability matrix (FR → test cases)

| FR | Test cases | Level |
|---|---|---|
| FR-1.1 email intake | TC-INT-01 parse full payload · TC-INT-02 HTML-only body fallback | Feature |
| FR-1.2 web form | TC-INT-03 form creates ticket + honeypot/rate limit | Feature |
| FR-1.3 API create | TC-INT-04 token auth, 201 contract, 422 validation | Feature |
| FR-1.4 threading | TC-INT-05 match via References · TC-INT-06 fallback subject token; no match → new ticket | Feature |
| FR-1.5 AI-independent intake | TC-INT-07 gateway throwing → ticket persisted unlabelled, `needs_manual_triage` + in manual queue | Feature |
| FR-1.6 attachments | TC-INT-08 stored, size cap enforced | Feature |
| FR-1.7 abuse protection | TC-SEC-02 webhook signature · TC-SEC-03 rate limits | Feature |
| FR-2.1 triage fields | TC-TRI-01 all five fields persisted from structured output | Feature |
| FR-2.2 schema handling | TC-TRI-02 invalid → exactly one retry → applied · TC-TRI-03 twice invalid → manual queue, outcome `invalid_output` | Contract |
| FR-2.3 confidence routing | TC-TRI-04 min confidence < threshold → `needs_manual_triage`, labels not applied | Feature |
| FR-2.4 call logging | TC-TRI-05 `ai_calls` row: model, tokens, cache reads, cost, latency, status | Feature |
| FR-2.5 re-run triage | TC-TRI-06 manual re-run replaces labels, logs new call | Feature |
| FR-3.1 kanban/list | TC-WSP-01 status columns + drag transition · TC-WSP-02 filters combine | Feature |
| FR-3.2 ticket detail | TC-WSP-03 thread order, triage panel, internal notes never in outbound mail | Feature |
| FR-3.3 SLA | TC-WSP-04 due-at computed from policy; overdue flag; first response clears countdown | Feature |
| FR-3.4 canned responses | TC-WSP-05 insertable, locale-aware | Feature |
| FR-3.5 assignment log | TC-WSP-06 every transition writes `activity_log` | Feature |
| FR-4.1 articles | TC-DRA-01 CRUD + only published used in retrieval | Feature |
| FR-4.2 retrieval | TC-DRA-02 top-4 by weighted FTS; results logged as citations | Unit + Feature |
| FR-4.3 streamed draft | TC-DRA-03 SSE event sequence delta→citations→done; draft persisted once | Feature |
| FR-4.4 language | TC-DRA-04 FR ticket + EN articles → FR draft (asserted via fake prompt capture) | Feature |
| FR-4.5 HITL send | TC-DRA-05 send delivers mail + appends thread · TC-DRA-06 no code path auto-sends (arch/behaviour assertion) | Feature |
| FR-4.6 ungrounded banner | TC-DRA-07 no relevant article → `grounded=false` + banner flag in payload | Feature |
| FR-4.7 similarity | TC-DRA-08 unedited ≥ 0.95 · edited < 0.95 · stored at send time | Unit + Feature |
| FR-5.1 ops dashboard | TC-ANA-01 volumes/FRT/SLA computed correctly on seeded fixtures | Feature |
| FR-5.2 AI dashboard | TC-ANA-02 acceptance rate from similarity data; manual-triage rate | Feature |
| FR-5.3 cost dashboard | TC-ANA-03 €/day aggregation; cache-hit rate from `ai_calls` | Feature |
| FR-5.4 CSV export | TC-ANA-04 export matches filters | Feature |
| FR-6.1 roles | TC-SEC-01 full permissions matrix (SPEC §6.7) as a dataset-driven policy test | Feature |
| FR-6.2 settings | TC-ADM-01 runtime changes take effect without redeploy (threshold, model toggle) | Feature |
| FR-6.3 i18n | TC-ADM-02 no missing translation keys EN/FR (key-parity assertion) | Unit |
| FR-6.4 demo mode | TC-ADM-03 guest read-only; `demo:reset` restores seeded state | Feature |
| NFR-4 GDPR | TC-GDPR-01 retention purge deletes past-retention tickets · TC-GDPR-02 anonymization keeps stats but removes PII | Feature |

## 5. Written test cases (critical paths)

Format: Given / When / Then. These are the cases most likely to regress; the matrix above lists the rest.

**TC-INT-05 — Email threading via headers (FR-1.4)**
Given an open ticket whose last outbound message carried `Message-ID <m1@triagedesk>`,
when the inbound webhook delivers a payload with `References: <m1@triagedesk>`,
then no new ticket is created, the message is appended to the ticket, and its status moves `waiting → open`.

**TC-INT-07 — AI down never blocks intake (FR-1.5 / NFR-2)**
Given `FakeClaudeGateway` configured to always throw `InternalServerException`,
when a ticket arrives by any channel,
then the webhook/form/API still answers 2xx, the ticket exists unlabelled with status `new` and `needs_manual_triage = true`, appears in the manual queue (S5), and the triage job has recorded 3 failed attempts with backoff.

**TC-TRI-02/03 — Invalid structured output (FR-2.2)**
Given the fake returns malformed JSON once then a valid payload,
when triage runs, then labels are applied and `ai_calls` shows two calls.
Given the fake returns malformed JSON twice,
then the ticket is flagged `needs_manual_triage`, `triage_results.outcome = invalid_output`, and no partial labels are applied.

**TC-TRI-04 — Low confidence routes to a human (FR-2.3, US-9)**
Given a valid triage payload with `priority.confidence = 0.40` and threshold 0.70,
when triage completes,
then `needs_manual_triage = true`, no priority is set on the ticket, and the manual queue lists it with the low-confidence field highlighted.

**TC-DRA-04 — Draft language follows the ticket (FR-4.4)**
Given a ticket with triage language `fr` and only English published articles,
when a draft is requested,
then the prompt captured by the fake instructs French output and the persisted draft fixture is French.

**TC-DRA-05/06 — HITL is absolute (FR-4.5, invariant #1)**
Given a completed draft,
when the agent clicks send with edited text,
then exactly one outbound email is sent with the edited text and the thread gains one `agent_reply`.
And: a repository-wide behaviour test asserts no listener/job/command dispatches outbound customer mail without a `sent_by` user id (`reply_drafts.sent_by`, SPEC §6.4).

**TC-DRA-08 — Acceptance metric integrity (FR-4.7)**
Given a draft "Hello world." sent unchanged → similarity 1.0;
given a heavily rewritten send → similarity < 0.95 and the AI dashboard's acceptance rate reflects 1 of 2.

**TC-SEC-01 — Permissions matrix (FR-6.1)**
A dataset-driven test iterates SPEC §6.7 (role × capability) and asserts allow/deny per route/policy — guests can never mutate.

**TC-SEC-02 — Webhook signature (FR-1.7)**
Valid signature → 200 + job queued. Tampered body or missing signature → 403, nothing persisted, warning logged.

**TC-GDPR-01/02 — Retention & erasure (NFR-4)**
Tickets older than `TRIAGEDESK_RETENTION_DAYS` are purged by the scheduled command (attachments included); `gdpr:anonymize {email}` blanks PII on tickets/messages while `ai_calls` aggregates survive.

## 6. Golden set (AI regression, SPEC §4.7)

- **Location & format**: `tests/Fixtures/golden/tickets.jsonl` — one JSON object per line: `{id, subject, body, expected: {category, priority, sentiment, language}}`, plus an optional `"ambiguous": true` marking the deliberately vague items. The marker is what makes the calibration check below runnable: without it the runner cannot tell which items are *expected* to come back uncertain.
- **Composition (30 items)**: all categories ≥ 5 each · ~60 % FR / 40 % EN · ≥ 6 negative-sentiment · 3 deliberately ambiguous (expected low confidence).
- **Runner**: `php artisan ai:golden-run` executes the real triage pipeline against the live API, writes `storage/golden-report.md` with per-field accuracy, macro accuracy, and confidence calibration (accuracy within confidence buckets 0.7–0.8/0.8–0.9/0.9–1.0).
- **CI**: dedicated `ai-regression` workflow — `workflow_dispatch` + weekly cron + PRs labelled `run-golden`. Requires the `ANTHROPIC_API_KEY_CI` secret; report uploaded as a build artifact and summarised in the PR. **Advisory thresholds**: category accuracy < 85 % or priority accuracy < 75 % ⇒ warning banner in the report; ambiguous items must yield min-confidence < threshold (calibration check).
- **Update policy**: golden items are append-only; changing an expected label requires a PR note explaining why.
- **Cost note**: one run ≈ 30 triage calls ≈ negligible (< €0.10 with caching); still never run on merge gate to keep PRs free and fast.

## 7. NFR verification methods

| NFR | Method |
|---|---|
| NFR-1 perf | Feature tests assert queue dispatch immediacy; timed smoke on the deployed demo (stopwatch protocol in §8-S4): 10 tickets → p95 triage < 30 s; SSE first token < 5 s measured in browser dev-tools |
| NFR-2 reliability | TC-INT-07 + fake-failure matrix (rate-limit, 5xx, refusal); Queue-worker retry config asserted in tests |
| NFR-3 security | TC-SEC-01/02/03 + release checklist: secrets scan (gitleaks in CI), debug off, HTTPS-only |
| NFR-4 GDPR | TC-GDPR-01/02 + deployment runbook drill |
| NFR-5 observability | Log-shape assertions (JSON keys) on one representative flow; `/up` monitored (DEPLOYMENT §7) |
| NFR-6 accessibility | Manual keyboard walkthrough per sprint + Lighthouse a11y ≥ 90 on S2/S4/S7 before release |
| NFR-7 cost | Observe cost dashboard during week after launch; alarm test with €0.01 threshold |
| NFR-8 quality | CI gates themselves |

## 8. Manual verification checklists (sprint exit)

**S1 — Ticketing core**: create ticket via email fixture, form, API → all appear; reply email lands in-thread; kanban drag persists; agent cannot open settings; activity log filled.
**S2 — Triage**: new ticket labelled < 30 s locally; kill the fake key → ticket still created (unlabelled, `needs_manual_triage`); lower threshold to 0.99 → everything routes manual; `ai_calls` visible in DB with cost > 0.
**S3 — Drafts**: draft streams visibly; citations listed and clickable; FR ticket → FR draft; delete all articles → ungrounded banner; send → Mailpit (local) shows the email; edited send lowers acceptance rate.
**S4 — Launch**: dashboards match seeded expectations (spot-check 3 numbers by SQL); SLA badge counts down; locale switch flips whole UI; guest can browse but every mutating control is disabled; `demo:reset` restores counts; Lighthouse a11y ≥ 90; stopwatch protocol on the deployed instance (NFR-1).

Each executed checklist is logged with date + result in SPRINTS.md (sprint retro block).

## 9. Defect management

| Severity | Definition | Rule |
|---|---|---|
| S1 | Data loss, security hole, HITL invariant broken | Fix immediately; blocks everything |
| S2 | MUST requirement broken, no workaround | Blocks sprint exit |
| S3 | SHOULD broken or MUST with workaround | Schedule within next sprint |
| S4 | Cosmetic / polish | Backlog |

Defects are GitHub issues labelled `bug/S1`…`bug/S4` with a reproduction, expected-vs-actual, and the FR reference.

## 10. Entry / exit criteria per level

- **Entry to feature testing**: migrations + factories exist for the entities involved.
- **Entry to golden-set runs**: triage pipeline passes all TC-TRI cases with the fake.
- **Exit of the plan (release)**: every §4 row implemented and green · §8 checklists logged · golden report reviewed · gates in §2 satisfied.
