<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTicketRequest;
use App\Jobs\TriageTicket;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * REST intake channel (FR-1.3): authenticated clients open tickets over HTTP.
 * Like every intake path, it never depends on the AI (invariant #2, FR-1.5) —
 * the ticket lands as `new` for triage to pick up later.
 */
final class TicketController extends Controller
{
    public function store(StoreTicketRequest $request): JsonResponse
    {
        /** @var array{subject: string, message: string, requester: array{name: string, email: string}} $data */
        $data = $request->validated();

        $ticket = DB::transaction(function () use ($data): Ticket {
            $ticket = Ticket::create([
                'subject' => $data['subject'],
                'status' => TicketStatus::New,
                'requester_name' => $data['requester']['name'],
                'requester_email' => $data['requester']['email'],
            ]);

            $ticket->messages()->create([
                'kind' => MessageKind::Customer,
                'author_id' => null,
                'from_email' => $data['requester']['email'],
                'body_text' => $data['message'],
            ]);

            // Triage every new ticket whatever the channel (FR-2.1); queued
            // after commit so intake never depends on the AI (FR-1.5).
            TriageTicket::dispatch($ticket->id)->afterCommit();

            return $ticket;
        });

        return response()->json([
            'id' => $ticket->id,
            'status' => $ticket->status->value,
            'url' => url('/tickets/'.$ticket->id),
        ], 201);
    }
}
