<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| AI configuration (SPECIFICATION.md §4.2 / §4.6)
|--------------------------------------------------------------------------
|
| Model IDs, token caps and pricing live here — never hardcoded in code
| (CLAUDE.md). Prices are per-MTok in USD (Anthropic's billing currency) and
| converted to euros with a fixed, documented rate so cost_eur is deterministic
| and unit-testable. Admin-tunable overrides (model toggle, threshold, alarm)
| land in the settings table in task 2.6 (FR-6.2).
|
*/

return [

    // Model per task. Triage may be routed to Haiku via the admin toggle (2.6);
    // Opus 4.8 is the default cost/quality choice (§4.2).
    'models' => [
        'triage' => env('TRIAGEDESK_TRIAGE_MODEL', 'claude-opus-4-8'),
        'draft' => env('TRIAGEDESK_DRAFT_MODEL', 'claude-opus-4-8'),
    ],

    // Output token caps (§4.6): triage stays terse, drafts are longer.
    'max_tokens' => [
        'triage' => 1000,
        'draft' => 2000,
    ],

    // Per-MTok prices in USD, keyed by model id. cache_read is billed at 0.1x
    // base input, cache_write (5-minute) at 1.25x (Anthropic pricing).
    'prices' => [
        'claude-opus-4-8' => [
            'input' => 5.0,
            'output' => 25.0,
            'cache_read' => 0.5,
            'cache_write' => 6.25,
        ],
        'claude-haiku-4-5' => [
            'input' => 1.0,
            'output' => 5.0,
            'cache_read' => 0.1,
            'cache_write' => 1.25,
        ],
    ],

    // Minimum field confidence required to apply triage labels (FR-2.3). Below
    // this, the ticket is flagged for manual triage instead of guessing. Admin
    // overrides land in the settings table in task 2.6 (FR-6.2).
    'confidence_threshold' => (float) env('TRIAGEDESK_CONFIDENCE_THRESHOLD', 0.70),

    // Grounding retrieval (FR-4.2). Scores come from ts_rank_cd with
    // normalisation 32 (rank/(rank+1)), so they are bounded in [0,1) and
    // comparable between tickets — which is what makes an absolute relevance
    // floor meaningful.
    'retrieval' => [
        // k = 4 published articles per draft (FR-4.2).
        'top_k' => 4,

        // Below this score an article is not considered relevant enough to
        // ground a reply; when nothing clears it the draft is flagged
        // "ungrounded" (FR-4.6). Calibrated so a single body-term match barely
        // passes (a lone B-weight hit scores ~0.29) while incidental overlap
        // does not. It is a starting point, to be re-tuned once the corpus is
        // real — the same way the confidence threshold was (§4.7).
        'min_score' => 0.25,

        // Guards against a pathological query: a long thread can yield hundreds
        // of lexemes, and every one of them widens the OR-query.
        'max_query_terms' => 40,
        'max_query_chars' => 4000,
    ],

    // ai:golden-run spends real tokens, so it only runs unattended in CI
    // (CLAUDE.md, §4.7). Resolved here rather than through env() at call time so
    // the guard survives config caching. Elsewhere it needs an explicit --force.
    'golden_run_allowed' => filter_var(env('CI', false), FILTER_VALIDATE_BOOL),

    // Daily AI-cost alarm in euros (§7.1, FR-6.2). Sized as a tripwire: normal
    // demo spend is ~€0.03-0.10/day, so €1 fires at ~10x normal. Admin-
    // overridable at runtime through the settings table.
    'daily_cost_alarm_eur' => (float) env('TRIAGEDESK_DAILY_COST_ALARM_EUR', 1),

    // Fixed USD->EUR rate (§4.6): a versioned config constant, not a live FX
    // lookup and deliberately not env-tunable, so cost computation stays
    // deterministic and reviewable. As of 2026-08-03. Changing it is a config
    // edit like any other; the drift a fixed rate accumulates against the
    // market is an accepted trade-off for a demo cost dashboard.
    'usd_eur_rate' => 0.92,

];
