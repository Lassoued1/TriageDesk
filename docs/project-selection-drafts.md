# Portfolio Project Selection — Spec Drafts (A / B / C)

**Date:** 2026-07-18 · **Decision:** **Draft B — TriageDesk — selected** for development.
Drafts A and C are preserved here as candidates for future portfolio projects.
Rendered version: https://claude.ai/code/artifact/cbcfb109-f0bf-4a55-b3a7-33da59c724c7

**Shared foundations (all three):** PHP 8.3 · Laravel 12 · PostgreSQL · Redis queues (Horizon) · official Anthropic PHP SDK (`anthropic-ai/sdk`) · Docker Compose · Pest · GitHub Actions CI · deployed live demo.

---

## Draft A — DocuMind — Chat With Your Documents (RAG) — *kept for later*

> A self-hosted knowledge base: upload PDFs and docs, ask questions in plain language, get answers streamed token-by-token — every claim linked to the exact source page.

**Problem.** Company knowledge lives in PDFs, manuals and wikis nobody reads. Answering "what does the warranty actually cover?" means twenty minutes of scrolling.

**MVP scope**
- Collections & uploads — workspaces holding PDF, DOCX, Markdown, TXT; drag-and-drop with live per-file processing status
- Ingestion pipeline — extraction → semantic chunking → embeddings → vector index; queued, idempotent, re-runnable
- Chat — token-streamed answers (SSE), conversation history, follow-ups in context
- Citations — every answer cites document + page; click opens a viewer scrolled to the highlighted passage
- Grounded mode — answers only from retrieved sources or "not in the knowledge base" (hallucination guard)
- Public share links — read-only demo link per collection

**AI / LLM design**
- Voyage AI embeddings in Postgres + pgvector; hybrid search (vector + Postgres full-text) with reciprocal rank fusion
- Claude Opus 4.8 generation with citation-enforcing prompts; native page-level citations for direct-PDF Q&A on small collections
- Query rewriting / chunk filtering as a cheap pre-step (routable to Haiku 4.5)
- Prompt caching on stable context; cache-hit rate in admin panel
- Golden Q&A set in CI measuring retrieval hit-rate and answer faithfulness

**Stack extras:** pgvector · Voyage AI · SSE · Inertia + Vue 3 · smalot/pdfparser
**Milestones:** M1 ingestion pipeline → M2 vector search + Q&A → M3 streaming/citations/viewer → M4 hybrid search, grounded mode, evals, share links, deploy
**Portfolio value:** RAG is the most-discussed LLM architecture in interviews — built end-to-end in PHP, which almost nobody does. Effort: medium-high, 4–5 weeks part-time.

---

## Draft B — TriageDesk — AI-Assisted Support Helpdesk — ✅ **SELECTED**

> A helpdesk that reads every incoming ticket before you do — classifying, prioritising and drafting a grounded reply, while a human stays in control of every send.

Full specification: see [`SPECIFICATION.md`](./SPECIFICATION.md).

**Summary of the selected draft**
- Omnichannel intake (email piping, web form, REST API); intake never blocked by AI
- AI triage on arrival: category, priority, sentiment, language, summary — structured outputs against a strict JSON schema, per-field confidence, manual queue below threshold
- Agent workspace: kanban, SLA countdowns, internal notes, canned responses
- Suggested replies grounded in help-centre articles (light RAG), streamed, cited — human edits/approves/sends, never auto-sent
- Analytics: volume, FRT/resolution, **AI acceptance rate**, cost per ticket, cache hit rate
- Model strategy: Claude Opus 4.8 default; optional documented routing of classification to Haiku 4.5

**Why selected:** closest to real-world enterprise deployments — async pipelines, cost-aware routing, human-in-the-loop UX, and a measurable ROI metric. Effort: medium, 3–4 weeks part-time.

---

## Draft C — TalentLens — AI CV Screening & Matching — *kept for later*

> A job description plus a stack of CVs in; structured candidate profiles, explainable match scores and tailored screening questions out — with fairness controls built in.

**Problem.** Recruiters skim hundreds of CVs per role. Screening is slow, inconsistent and bias-prone — and pure "AI ranks people" tools are rightly distrusted. The pitch: structured, explainable, auditable assistance.

**MVP scope**
- Job postings with weighted criteria (skills, experience, languages, location)
- Bulk CV upload (PDFs incl. scanned); queued processing with per-file progress
- Structured extraction to strict-schema JSON profiles, automatic retry on invalid output
- Matching & ranking: per-criterion scores with written justifications; ranked shortlist, side-by-side compare
- Screening kit: generated interview questions per candidate; CSV/PDF export
- Fairness & GDPR: optional blinding (name/photo/age stripped in PHP before any model call), PII redaction, retention policy, audit trail

**AI / LLM design**
- Claude Opus 4.8 reads PDFs natively, including scanned CVs (vision) — no separate OCR stage
- Strict structured outputs; the app never parses free text
- Two-stage scoring: deterministic PHP rubric + LLM qualitative assessment — ranking stays auditable
- Message Batches API for bulk processing at 50% token price; per-candidate cost tracking

**Stack extras:** PDF vision input · Batches API · strict JSON schema · Inertia + Vue 3 · dompdf
**Milestones:** M1 jobs + upload + extraction → M2 validated profiles + review UI → M3 scoring/ranking/justifications → M4 compare, blinding, exports, audit, deploy
**Portfolio value:** document AI with strict schemas, explainable scoring and a serious ethics/GDPR posture — shows judgment, not just integration. Effort: medium-high, 4–5 weeks part-time.
