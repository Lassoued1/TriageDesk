<?php

declare(strict_types=1);

return [
    // S8 settings — runtime-tunable configuration (FR-6.2).
    'title' => 'Settings',
    'subtitle' => 'Tune the system without a redeploy. Changes apply to the next triage run.',
    'save' => 'Save',
    'saved' => 'Settings saved.',
    'ai' => [
        'title' => 'AI triage',
        'threshold' => 'Confidence threshold',
        'threshold_help' => 'Below this minimum field confidence, a ticket goes to the manual triage queue instead of being labelled.',
        'model' => 'Classification model',
        'model_help' => 'Haiku is cheaper but less accurate — a deliberate cost/quality trade-off.',
        'cost_alarm' => 'Daily cost alarm (€)',
        'cost_alarm_help' => 'Raises an alarm once a day’s AI spend passes this amount.',
    ],
    'categories' => [
        'title' => 'Categories',
        'add' => 'New category',
        'add_button' => 'Add',
        'placeholder' => 'e.g. Billing',
        'empty' => 'No categories yet — triage needs at least one.',
        'retire' => 'Retire',
        'restore' => 'Restore',
        'help' => 'Only active categories are offered to the classifier. Retiring one keeps existing tickets untouched.',
    ],
    'errors' => [
        'unknown_model' => 'That model has no configured pricing.',
        'duplicate_category' => 'That category already exists.',
    ],
    'sla' => [
        'title' => 'First-response targets',
        'minutes' => 'minutes',
        'help' => 'Applies to tickets opened from now on. Deadlines already set on open tickets are left alone — an SLA is a promise made when the ticket arrived.',
    ],
];
