<?php

declare(strict_types=1);

return [
    // S10 demo landing (FR-6.4).
    // The layout appends the product name, so this must not repeat it.
    'title' => 'Live demo',
    'heading' => 'TriageDesk',
    'subheading' => 'An AI-assisted support desk where a human approves every reply that reaches a customer.',
    'explore' => 'Explore the demo',
    'read_only' => 'Read-only guest access — nothing you click can change the data.',
    'reset_notice' => 'The dataset is seeded and restored every night, so it always looks like this.',
    'open_ticket' => 'Send a ticket like a customer',
    'sign_in' => 'Sign in instead',
    'points' => [
        'triage' => [
            'title' => 'Triage that explains itself',
            'body' => 'Every ticket is classified with a confidence score, and anything the model was unsure of waits in a human queue.',
        ],
        'drafts' => [
            'title' => 'Drafts grounded in the help centre',
            'body' => 'Replies are written from retrieved articles and cite them. An ungrounded draft says so rather than inventing a source.',
        ],
        'measures' => [
            'title' => 'Numbers that are allowed to look bad',
            'body' => 'Acceptance rate, manual-triage rate and euros spent, measured rather than claimed.',
        ],
    ],
];
