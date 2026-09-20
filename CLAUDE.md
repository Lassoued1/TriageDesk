# TriageDesk — Instructions for AI coding agents

TriageDesk is an AI-assisted customer-support helpdesk: PHP 8.3, Laravel 12, Livewire 3, PostgreSQL 16, Redis/Horizon, Claude API via the official `anthropic-ai/sdk`. It is a portfolio project — code quality is part of the product.

**Current phase:** Sprint 4 (analytics, i18n, demo mode, launch) **code-complete** — SLA policies and live countdowns (4.1), the three S7 dashboards (4.2), filtered ticket and metrics CSV export (4.3), the locale actually applied plus an EN/FR key-parity test (4.4), demo mode with the §7.2 dataset and `demo:reset` (4.5), retention purge and erasure-on-request (4.6), preflight, spend alarm, `ai:ping` and the backup/restore/smoke scripts (4.7), README (4.8). **Open:** the manual S4 checklist and the go-live checklist (DEPLOYMENT §8.1) are the user's to execute, then `v1.0.0` is tagged. See `docs/SPRINTS.md`.

Two limits recorded in S3, both deliberate and now stated on screen and in the README: full-text retrieval only bridges languages on shared vocabulary (a wholly French ticket retrieves nothing from an English corpus — the reply stays French but ungrounded; pgvector is the documented fix, §12), and prompt caching is inert below the provider's ~1k-token minimum prefix, so the cache-hit metric (FR-5.3) legitimately reads 0 %.

## Read first, in this order

1. `docs/SPECIFICATION.md` — requirements (FR/NFR), architecture, data dictionary, API contracts. The master document; nothing may contradict it.
2. `docs/SPRINTS.md` — what to build now, in what order, and each sprint's exit gate.
3. `docs/TEST_PLAN.md` — the test you must write is already named there (traceability matrix §4).
4. `docs/DEPLOYMENT.md` — only when touching infra, CI, or config.

## Product invariants (never violate, never "temporarily" bypass)

1. **HITL is absolute**: no code path may send a customer-facing message without an approving user id. There is a test enforcing this (TC-DRA-06); do not weaken it.
2. **Intake never depends on AI**: ticket persistence must succeed when every AI call fails.
3. **All Claude calls go through `App\Ai\ClaudeGateway`**: never import the `Anthropic\` namespace elsewhere (arch test TC-ARC-01). Every call logs model, tokens, cache reads, cost, latency into `ai_calls`.
4. **Structured outputs only**: the app never parses free text from the model. Schemas are strict (`additionalProperties: false`).
5. **Secrets via env only** — never committed, never logged.

## Conventions

- `declare(strict_types=1)` in every file; final classes by default; PHP backed enums for all statuses/roles/priorities.
- Formatting: Laravel Pint (run before committing). Static analysis: Larastan **level 8** — fix, don't baseline.
- Tests: Pest 3. A task is not done without its tests. Feature tests name their requirement: `it('… (FR-1.4)')`. Never call the live Claude API in tests — bind `FakeClaudeGateway`. Golden-set runs (`ai:golden-run`) are CI-only (scheduled weekly + on-demand `workflow_dispatch`/`run-golden` label), never on developer machines.
- i18n: every user-facing string through translation keys; **add EN and FR together** (key-parity test TC-ADM-02 will fail otherwise).
- Models/prices/caps live in `config/ai.php`; runtime-tunable settings in the `settings` table (FR-6.2). No hardcoded model IDs outside config.
- Git: conventional commits (`feat:`, `fix:`, `test:`, `docs:`, `chore:`). Work directly on `main` — no per-task branches. The full test suite must pass locally before every push; the `quality` CI gate runs on each push to `main`.

## Commands (once scaffolded)

| Purpose | Command |
|---|---|
| Dev stack | `docker compose up -d` (postgres, redis, mailpit) |
| App | `php artisan serve` + `npm run dev` |
| Queues | `php artisan queue:listen` — `composer dev` already runs it. **Not** `horizon`: `laravel/horizon` is not a dependency (and needs `pcntl`, absent on Windows). |
| Tests | `vendor/bin/pest` (use `--filter` while iterating) |
| Static | `vendor/bin/pint --test` · `vendor/bin/phpstan analyse` |
| Golden set | `php artisan ai:golden-run` (CI only — costs tokens) |
| Demo data | `php artisan migrate:fresh --seed` · `php artisan demo:reset` |

## Definition of done (per task)

Code + named tests green · Pint/Larastan clean · EN+FR translations · no invariant violated · relevant FR acceptance criteria demonstrably met · CI green on `main`.

## Specialised agents

- `.claude/agents/spec-reviewer.md` — reviews a change against the specification and invariants; use before opening a PR.
- `.claude/agents/qa-engineer.md` — writes/extends Pest tests per the traceability matrix; use when covering a requirement.
