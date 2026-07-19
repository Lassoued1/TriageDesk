# TriageDesk — Documentation Map

| Read order | Document | What it answers |
|---|---|---|
| 1 | [`SPECIFICATION.md`](./SPECIFICATION.md) **(master)** | What are we building? Requirements (FR/NFR), user stories, AI design, architecture, data dictionary, API contracts, screens, permissions, config, demo spec |
| 2 | [`SPRINTS.md`](./SPRINTS.md) | In what order? Sprint 0–4, ordered steps, estimates, deliverables, demo scripts, exit gates, retro log |
| 3 | [`TEST_PLAN.md`](./TEST_PLAN.md) | How do we prove it works? Quality gates, FR→test traceability, written test cases, golden set, NFR verification, manual checklists |
| 4 | [`DEPLOYMENT.md`](./DEPLOYMENT.md) | How does it run? Environments, topology, CI/CD, env vars, backups, monitoring, security, GDPR ops, go-live, rollback, runbooks |
| — | [`../CLAUDE.md`](../CLAUDE.md) | Standing instructions for AI coding agents (invariants, conventions, commands, DoD) |
| — | [`../.claude/agents/`](../.claude/agents/) | Specialised agents: `spec-reviewer`, `qa-engineer` |
| — | [`project-selection-drafts.md`](./project-selection-drafts.md) | Why this project? Drafts A/B/C and the selection record (B chosen 2026-07-18) |

**Rules of the pack**

- `SPECIFICATION.md` is the single source of truth; companions add detail and may never contradict it. Conflicts are resolved by amending the spec (with a change-log entry), not by drifting.
- Requirement changes bump the spec version (§13 change log) and ripple into TEST_PLAN §4 (traceability) the same day.
- Living sections: SPRINTS §8 (retro log) and DEPLOYMENT ops journal are updated during execution; everything else changes only by decision.
