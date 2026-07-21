<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * The capabilities of the permissions matrix (SPECIFICATION.md §6.7).
 *
 * Each case is registered as a Laravel Gate ability (see AuthServiceProvider),
 * so routes and Livewire components authorize with `can:<value>` and the whole
 * matrix is verified by the dataset-driven TC-SEC-01.
 */
enum Capability: string
{
    use HasValues;

    case ViewTickets = 'view_tickets';                 // + dashboards (read-only for guests)
    case ChangeStatusOrAssign = 'change_status_or_assign';
    case GenerateDraft = 'generate_draft';
    case SendReply = 'send_reply';
    case ManageArticles = 'manage_articles';           // articles & canned responses
    case ManageSettings = 'manage_settings';           // settings, users, SLA, AI config
    case RerunTriage = 'rerun_triage';
}
