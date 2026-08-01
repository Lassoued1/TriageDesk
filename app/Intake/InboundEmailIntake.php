<?php

declare(strict_types=1);

namespace App\Intake;

use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Turns a normalized inbound email into a persisted ticket + customer message.
 * Intake never depends on the AI (invariant #2, FR-1.5): a new ticket lands as
 * `new`, triage runs later and separately.
 *
 * A reply is threaded onto its existing ticket via {@see ThreadMatcher} (FR-1.4)
 * rather than opening a duplicate.
 */
final class InboundEmailIntake
{
    public function __construct(private readonly ThreadMatcher $matcher) {}

    public function record(InboundEmail $email): Ticket
    {
        return DB::transaction(function () use ($email): Ticket {
            $ticket = $this->matcher->match($email);

            if ($ticket === null) {
                $ticket = Ticket::create([
                    'subject' => $email->resolvedSubject(),
                    'status' => TicketStatus::New,
                    'requester_name' => $email->fromName ?? $email->fromEmail,
                    'requester_email' => $email->fromEmail,
                ]);
            } else {
                $this->reopen($ticket);
            }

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

    /**
     * A customer reply revives a dormant conversation: `waiting`, `resolved` and
     * `closed` tickets move back to `open` (TC-INT-05). Already-active tickets
     * (`new`, `open`) keep their status.
     */
    private function reopen(Ticket $ticket): void
    {
        if (in_array($ticket->status, [TicketStatus::Waiting, TicketStatus::Resolved, TicketStatus::Closed], true)) {
            $ticket->update(['status' => TicketStatus::Open]);
        }
    }
}
