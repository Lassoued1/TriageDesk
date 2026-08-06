<?php

declare(strict_types=1);

return [
    // S2 Kanban board + S3 ticket list (FR-3.1 / FR-6.3).
    'nav' => [
        'board' => 'Board',
        'list' => 'Tickets',
        'triage_queue' => 'Triage queue',
        'articles' => 'Articles',
        'settings' => 'Settings',
    ],
    'board' => [
        'title' => 'Board',
        'empty' => 'No tickets',
    ],
    'list' => [
        'title' => 'Tickets',
        'empty' => 'No tickets match these filters.',
        'reset' => 'Reset filters',
    ],
    'filters' => [
        'category' => 'Category',
        'priority' => 'Priority',
        'assignee' => 'Assignee',
        'language' => 'Language',
        'all' => 'All',
        'unassigned' => 'Unassigned',
    ],
    'columns' => [
        'subject' => 'Subject',
        'requester' => 'Requester',
        'status' => 'Status',
        'priority' => 'Priority',
        'category' => 'Category',
        'assignee' => 'Assignee',
        'language' => 'Language',
    ],
    'status' => [
        'new' => 'New',
        'open' => 'Open',
        'waiting' => 'Waiting',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ],
    'priority' => [
        'P1' => 'P1 — Urgent',
        'P2' => 'P2 — High',
        'P3' => 'P3 — Normal',
        'P4' => 'P4 — Low',
    ],
    'language' => [
        'en' => 'English',
        'fr' => 'French',
    ],
    'detail' => [
        'thread' => 'Conversation',
        'no_messages' => 'No messages yet.',
        'internal_badge' => 'Internal',
        'agent' => 'Agent',
        'add_note' => 'Add an internal note',
        'note_placeholder' => 'Only your team can see this — never sent to the customer.',
        'note_submit' => 'Add note',
        'manage' => 'Manage',
        'status' => 'Status',
        'assignee' => 'Assignee',
        'assign_to_me' => 'Assign to me',
        'triage' => 'Triage',
        'not_triaged' => 'Not triaged yet.',
        'rerun_triage' => 'Re-run triage',
        'triage_rerun_queued' => 'Triage queued — labels refresh in a moment.',
        'sentiment' => 'Sentiment',
        'activity' => 'Activity',
        'no_activity' => 'No activity yet.',
    ],
    'activity' => [
        'status_changed' => 'changed status: :from → :to',
        'assigned' => 'changed the assignee',
        'unassigned' => 'unassigned the ticket',
        'manually_triaged' => 'triaged the ticket manually',
        'triage_rerun' => 're-ran triage',
    ],
    // S5 manual triage queue (FR-1.5 / FR-2.3).
    'triage_queue' => [
        'title' => 'Manual triage queue',
        'subtitle' => 'Tickets the AI could not label confidently. Review the suggestion, then apply the labels.',
        'empty' => 'Nothing waiting — every ticket has been triaged.',
        'no_suggestion' => 'No suggestion: triage never returned a usable result.',
        'choose' => 'Choose…',
        'apply' => 'Apply labels',
        'incomplete' => 'Pick both a category and a priority.',
        'outcome' => [
            'low_confidence' => 'Low confidence',
            'invalid_output' => 'Invalid output',
            'failed' => 'Triage failed',
            'applied' => 'Applied',
        ],
    ],
];
