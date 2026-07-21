<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * FR-3.1 — kanban columns: new → open → waiting → resolved → closed.
 */
enum TicketStatus: string
{
    use HasValues;

    case New = 'new';
    case Open = 'open';
    case Waiting = 'waiting';
    case Resolved = 'resolved';
    case Closed = 'closed';
}
