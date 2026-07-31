<?php

declare(strict_types=1);

namespace App\Intake;

use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Turns a normalized inbound email into a persisted ticket + first customer
 * message. Intake never depends on the AI (invariant #2, FR-1.5): the ticket
 * lands as `new`, triage runs later and separately.
 *
 * Task 1.4 adds threading here — matching a reply onto an existing ticket
 * instead of always opening a new one.
 */
final class InboundEmailIntake
{
    public function record(InboundEmail $email): Ticket
    {
        return DB::transaction(function () use ($email): Ticket {
            $ticket = Ticket::create([
                'subject' => $email->resolvedSubject(),
                'status' => TicketStatus::New,
                'requester_name' => $email->fromName ?? $email->fromEmail,
                'requester_email' => $email->fromEmail,
            ]);

            $ticket->messages()->create([
                'kind' => MessageKind::Customer,
                'author_id' => null,
                'from_email' => $email->fromEmail,
                'body_text' => $email->resolvedText(),
                'body_html' => $email->htmlBody,
                'message_id_header' => $email->messageId,
                'in_reply_to' => $email->inReplyTo,
            ]);

            return $ticket;
        });
    }
}
