<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Symfony\Component\Mime\Email;

/**
 * The one outbound customer-facing email in the system (FR-4.5).
 *
 * It is constructed from a persisted `agent_reply` message, never from raw
 * text: that message already carries the approving agent as its author, so
 * there is no way to build this mailable for something a human did not send
 * (invariant #1). The arch test TC-DRA-06 keeps it that way.
 *
 * Queued rather than sent inline — the thread row is the record of the send,
 * written and committed before the mail is dispatched, so a provider blip is
 * retried by Horizon instead of losing the audit trail.
 */
final class CustomerReply extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    // Named `reply`, not `message`: Laravel injects its own $message
    // (the outbound envelope) into every mail view.
    public function __construct(public readonly Message $reply) {}

    public function envelope(): Envelope
    {
        $ticket = $this->reply->ticket;

        if (! $ticket instanceof Ticket) {
            // Messages cascade with their ticket, so this means the ticket was
            // deleted between queueing and delivery. Fail the job rather than
            // mail a customer about a conversation that no longer exists.
            throw new RuntimeException("Reply {$this->reply->id} has no ticket to answer.");
        }

        return new Envelope(
            subject: 'Re: '.$ticket->subject,
            // Threading (FR-1.1): the reply carries the ticket id so a customer
            // answering it lands back on the same ticket rather than opening a
            // new one.
            using: [function (Email $email) use ($ticket): void {
                $email->getHeaders()->addTextHeader('References', "<ticket-{$ticket->id}@triagedesk>");
            }],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.customer-reply');
    }
}
