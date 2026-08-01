<?php

declare(strict_types=1);

return [
    // S2 Kanban board + S3 ticket list (FR-3.1 / FR-6.3).
    'nav' => [
        'board' => 'Board',
        'list' => 'Tickets',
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
];
