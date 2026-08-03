<?php

declare(strict_types=1);

namespace App\Intake;

use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Jobs\TriageTicket;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
        $ticket = DB::transaction(function () use ($email): Ticket {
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

            $message = $ticket->messages()->create([
                'kind' => MessageKind::Customer,
                'author_id' => null,
                'from_email' => $email->fromEmail,
                'body_text' => $email->resolvedText(),
                'body_html' => $email->htmlBody,
                'message_id_header' => $email->messageId,
                'in_reply_to' => $email->inReplyTo,
            ]);

            $this->storeAttachments($message, $email->attachments);

            return $ticket;
        });

        // Triage runs after the ticket is safely committed and never inside the
        // transaction: intake must succeed even if every AI call fails
        // (invariant #2, FR-1.5).
        TriageTicket::dispatch($ticket->id)->afterCommit();

        return $ticket;
    }

    /**
     * Persist each attachment's bytes to disk and its metadata to the thread
     * (FR-1.6). Files over the per-file cap are dropped, never the ticket:
     * intake stays resilient (invariant #2). The declared size is ignored; the
     * decoded byte length is authoritative.
     *
     * @param  list<InboundAttachment>  $attachments
     */
    private function storeAttachments(Message $message, array $attachments): void
    {
        $cap = $this->maxAttachmentBytes();

        foreach ($attachments as $attachment) {
            $binary = base64_decode($attachment->contentBase64, true);

            if ($binary === false) {
                continue;
            }

            $size = strlen($binary);

            if ($size === 0 || $size > $cap) {
                continue;
            }

            $path = sprintf(
                'attachments/%s/%s-%s',
                $message->ticket_id,
                (string) Str::ulid(),
                basename($attachment->filename),
            );

            Storage::put($path, $binary);

            $message->attachments()->create([
                'filename' => $attachment->filename,
                'mime' => $attachment->contentType,
                'size_bytes' => $size,
                'path' => $path,
            ]);
        }
    }

    private function maxAttachmentBytes(): int
    {
        $cap = config('services.inbound_mail.max_attachment_bytes');

        return is_int($cap) ? $cap : 10 * 1024 * 1024;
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
