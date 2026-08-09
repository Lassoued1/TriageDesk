<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Models\Ticket;
use App\Support\CsvDownload;
use App\Support\SlaClock;
use App\Support\TicketFilters;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ticket CSV export (FR-5.4).
 *
 * Takes the ticket list's filters verbatim (TicketFilters), so the file is the
 * view the agent was looking at rather than a second query that resembles it.
 * Gated on ViewTickets: the export shows nothing the screen does not, so it
 * needs no capability the screen does not (§6.7).
 */
final class ExportTicketsController extends Controller
{
    public function __invoke(Request $request, SlaClock $clock): StreamedResponse
    {
        Gate::authorize(Capability::ViewTickets->value);

        $query = TicketFilters::fromRequest($request)
            ->apply(Ticket::query()->with(['category', 'assignee']));

        return CsvDownload::make(
            'tickets-'.now()->format('Y-m-d').'.csv',
            [
                'id', 'subject', 'status', 'priority', 'category', 'assignee',
                'requester_name', 'language', 'sentiment', 'sla_state',
                'created_at', 'first_response_at', 'resolved_at', 'closed_at', 'sla_due_at',
            ],
            $this->rows($query, $clock),
        );
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Generator<int, array<int, string|null>>
     */
    private function rows(Builder $query, SlaClock $clock): Generator
    {
        // lazyById() keeps memory flat on an export with no upper bound, and
        // pages on the primary key rather than an offset, so a ticket arriving
        // mid-export cannot shift a row across a page boundary and be skipped.
        foreach ($query->lazyById() as $ticket) {
            yield [
                $ticket->id,
                $ticket->subject,
                $ticket->status->value,
                $ticket->priority?->value,
                $ticket->category?->name,
                $ticket->assignee?->name,
                // No requester_email column, deliberately: an exported file is
                // the easiest place for personal data to sprawl (NFR-4), and the
                // address answers none of the questions this CSV is opened for.
                $ticket->requester_name,
                $ticket->language,
                $ticket->sentiment?->value,
                $clock->stateOf($ticket)->value,
                // ISO-8601 with an offset. A bare "2026-08-09 14:00" in a file
                // that outlives the session it came from is a timestamp nobody
                // can place.
                $ticket->created_at?->toIso8601String(),
                $ticket->first_response_at?->toIso8601String(),
                $ticket->resolved_at?->toIso8601String(),
                $ticket->closed_at?->toIso8601String(),
                $ticket->sla_due_at?->toIso8601String(),
            ];
        }
    }
}
