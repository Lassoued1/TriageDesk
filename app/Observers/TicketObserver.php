<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Ticket;
use App\Support\SlaClock;

/**
 * Keeps `sla_due_at` in step with the ticket's priority (FR-3.3).
 *
 * An observer rather than a call in each writer: priority is set by automatic
 * triage, by the manual queue, and by a re-run, and a fourth writer will
 * appear. Recomputing here makes "the deadline always matches the priority"
 * structurally true instead of something every future caller has to remember —
 * the same reasoning as logging every AI call from a gateway decorator.
 */
final class TicketObserver
{
    public function __construct(private readonly SlaClock $clock) {}

    public function saving(Ticket $ticket): void
    {
        // Only a priority change moves the deadline. Anything else — a status
        // change, an assignment, the first response itself — leaves it alone.
        if (! $ticket->isDirty('priority')) {
            return;
        }

        $this->clock->refresh($ticket);
    }
}
