<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * FR-2.1 — P1 (most urgent) … P4; nullable on a ticket until triage runs.
 * SLA first-response targets are defined per priority (FR-3.3).
 */
enum TicketPriority: string
{
    use HasValues;

    case P1 = 'P1';
    case P2 = 'P2';
    case P3 = 'P3';
    case P4 = 'P4';
}
