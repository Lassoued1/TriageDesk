# TriageDesk

**AI-assisted customer-support helpdesk.** Every incoming ticket is read, classified,
prioritised and pre-answered by Claude — while a human agent approves every outgoing message.

> Portfolio project — PHP × LLM engineering showcase. Code quality is part of the product.

## Stack

PHP 8.3 · Laravel 12 · Livewire 3 · PostgreSQL 16 · Redis / Horizon ·
Claude API via the official `anthropic-ai/sdk` · Pest 3 · Larastan level 8 · Docker Compose.

## Product invariants

1. **HITL is absolute** — no customer-facing message is sent without an approving user id.
2. **Intake never depends on AI** — a ticket is always persisted, even if every AI call fails.
3. **Every AI decision is auditable** — model, tokens, cost, latency and confidence are stored per call.

## Documentation

| Read order | Document | Answers |
|---|---|---|
| 1 | [`docs/SPECIFICATION.md`](docs/SPECIFICATION.md) | What are we building? (master document) |
| 2 | [`docs/SPRINTS.md`](docs/SPRINTS.md) | In what order? |
| 3 | [`docs/TEST_PLAN.md`](docs/TEST_PLAN.md) | How do we prove it works? |
| 4 | [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) | How does it run? |
| — | [`CLAUDE.md`](CLAUDE.md) | Standing instructions for AI coding agents |

## Local development

```bash
# 1. Dependencies
composer install
npm install

# 2. Environment
cp .env.example .env
php artisan key:generate

# 3. Dev services (PostgreSQL 16, Redis, Mailpit)
docker compose up -d

# 4. Migrate & serve
php artisan migrate
php artisan serve      # app
npm run dev            # assets
php artisan horizon    # queues
```

## Quality gates

```bash
vendor/bin/pint --test      # formatting (PSR-12)
vendor/bin/phpstan analyse  # static analysis, Larastan level 8
vendor/bin/pest             # tests
```

CI must be green to merge. See [`docs/TEST_PLAN.md`](docs/TEST_PLAN.md) §2 for the full gate definition.

## Status

**Sprint 0 — walking skeleton.** See [`docs/SPRINTS.md`](docs/SPRINTS.md) for the delivery plan.

## License

[MIT](LICENSE) © 2026 Ibrahim Lassoued
