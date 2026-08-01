<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Single place that mutates a ticket's status or assignee and records the change
 * in the activity log (FR-3.5). Both the Kanban board and the ticket detail go
 * through here, so every transition is audited (TC-WSP-06).
 */
final class TicketWorkflow
{
    public function transition(Ticket $ticket, TicketStatus $to, User $actor): void
    {
        if ($ticket->status === $to) {
            return;
        }

        $from = $ticket->status;

        DB::transaction(function () use ($ticket, $to, $from, $actor): void {
            $ticket->update(['status' => $to]);
            $ticket->activities()->create([
                'user_id' => $actor->id,
                'event' => 'status_changed',
                'payload' => ['from' => $from->value, 'to' => $to->value],
            ]);
        });
    }

    public function assign(Ticket $ticket, ?User $assignee, User $actor): void
    {
        $toId = $assignee?->id;

        if ($ticket->assignee_id === $toId) {
            return;
        }

        $fromId = $ticket->assignee_id;

        DB::transaction(function () use ($ticket, $toId, $fromId, $actor): void {
            $ticket->update(['assignee_id' => $toId]);
            $ticket->activities()->create([
                'user_id' => $actor->id,
                'event' => $toId === null ? 'unassigned' : 'assigned',
                'payload' => ['from' => $fromId, 'to' => $toId],
            ]);
        });
    }
}
