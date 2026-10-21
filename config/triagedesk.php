<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Demo mode (FR-6.4, SPECIFICATION.md §7.1/§7.2)
    |--------------------------------------------------------------------------
    |
    | Switches on the S10 landing page, the one-click read-only guest login and
    | the nightly `demo:reset`. It is off by default and must stay off on any
    | deployment holding real customer conversations: the guest has a published
    | password, and the reset drops every row.
    |
    | This flag — not the environment — is what gates `demo:reset`. The public
    | demo *is* a production deployment; what makes wiping it safe is that its
    | data is seeded, and this is the switch that says so.
    |
    */

    'demo_mode' => (bool) env('TRIAGEDESK_DEMO_MODE', false),

    // Only the read-only guest retains a published password in production.
    'demo_staff_password' => env('TRIAGEDESK_DEMO_STAFF_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Ticket retention (NFR-4)
    |--------------------------------------------------------------------------
    |
    | How long a ticket and its conversation are kept before `tickets:purge`
    | deletes them, attachments and all. The number is published on the privacy
    | page, so changing it changes a promise made to customers — it is a
    | deployment decision, not a tuning knob.
    |
    */

    'retention_days' => (int) env('TRIAGEDESK_RETENTION_DAYS', 365),

];
