<?php

declare(strict_types=1);

return [
    // S7 dashboards (FR-5.1–5.3).
    'title' => 'Dashboards',
    'subtitle' => 'What the desk did, and what the AI was worth.',
    'days' => ':count d',
    'no_data' => 'Nothing in this period.',
    'export' => 'Export CSV',
    'tab' => [
        'ops' => 'Operations',
        'ai' => 'AI',
        'cost' => 'Cost',
    ],
    'ops' => [
        'median_frt' => 'Median first response',
        'median_resolution' => 'Median resolution',
        'sla_compliance' => 'SLA compliance',
        'volume_by_day' => 'Tickets per day',
        'by_category' => 'By category',
        'by_priority' => 'By priority',
    ],
    'ai' => [
        'acceptance_rate' => 'Acceptance rate',
        'manual_triage_rate' => 'Manual-triage rate',
        'confidence' => 'Triage confidence',
        'confidence_help' => 'Same buckets the golden-set report uses, so a reading here and a regression run can be compared directly.',
        'acceptance_help' => 'Acceptance is the share of sent replies the agent left essentially untouched (similarity ≥ 0.95). Manual-triage rate counts triage runs that could not label a ticket on their own — low confidence, invalid output or a failure.',
    ],
    'cost' => [
        'total' => 'Total AI spend',
        'per_ticket' => 'Spend per ticket',
        'cache_hit' => 'Prompt-cache hit rate',
        'alarm' => 'Today’s AI spend is €:spend, past the €:threshold daily alarm. Check the queue for a retry loop before it runs all night.',
        'per_day' => 'Euros per day',
        'tokens_per_day' => 'Tokens per day',
        'cache_help' => 'A 0 % cache hit rate is a true reading, not a fault: the provider only caches a prompt prefix above a model-dependent minimum (~1k tokens), and our system prompts are shorter than that, so the cache breakpoint is accepted and ignored. Spend per ticket divides total AI spend by tickets opened in the period — AI calls carry no ticket id, so it is a rate, not a per-ticket bill.',
    ],
];
