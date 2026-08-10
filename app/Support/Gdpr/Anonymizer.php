<?php

declare(strict_types=1);

namespace App\Support\Gdpr;

use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\TriageResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Erasure of one requester's personal data, keeping the statistics (NFR-4).
 *
 * Erasure, not deletion: the tickets stay so that volumes, SLA history and cost
 * remain true. What leaves is everything that points at a person — their name
 * and address, the words they wrote, the summary written about them, the drafts
 * quoting them, and every file they uploaded.
 *
 * The replacement address is a fresh opaque value, not a hash of the original.
 * A hashed email is pseudonymisation, not anonymisation: the space of real
 * addresses is small enough to walk. One value is used for the whole request,
 * so the person's tickets stay recognisable as one requester's history without
 * being traceable to them, and the `.invalid` TLD (RFC 2606) guarantees nothing
 * can ever be sent to it by accident.
 */
final class Anonymizer
{
    /**
     * Stored data rather than UI copy, so it is deliberately locale-independent:
     * a record must not read differently depending on who ran the erasure.
     */
    public const REDACTED = '[erased]';

    /**
     * @return array{tickets: int, messages: int, files: int, pseudonym: string}
     */
    public function erase(string $email): array
    {
        $pseudonym = 'erased-'.Str::lower((string) Str::ulid()).'@example.invalid';

        return DB::transaction(function () use ($email, $pseudonym): array {
            /** @var list<string> $ticketIds */
            $ticketIds = Ticket::query()->where('requester_email', $email)->pluck('id')->all();

            if ($ticketIds === []) {
                return ['tickets' => 0, 'messages' => 0, 'files' => 0, 'pseudonym' => $pseudonym];
            }

            $files = $this->deleteAttachments($ticketIds);

            // The whole thread goes, agent replies included: a reply restates
            // the customer's problem and often their name. Rows stay, so the
            // volume and response times are still true.
            $messages = Message::query()->whereIn('ticket_id', $ticketIds)->update([
                'body_text' => self::REDACTED,
                'body_html' => null,
                'message_id_header' => null,
                'in_reply_to' => null,
            ]);

            // Only where there was an address to begin with — an agent reply
            // has none, and inventing one would make the thread read as though
            // the customer wrote it.
            Message::query()
                ->whereIn('ticket_id', $ticketIds)
                ->whereNotNull('from_email')
                ->update(['from_email' => $pseudonym]);

            // The drafts quote the customer back at themselves; similarity and
            // the approver survive, so the acceptance rate (FR-5.2) and the HITL
            // record (invariant #1) are unaffected.
            ReplyDraft::query()
                ->whereIn('ticket_id', $ticketIds)
                ->whereNotNull('sent_text')
                ->update(['sent_text' => self::REDACTED]);

            ReplyDraft::query()->whereIn('ticket_id', $ticketIds)->update(['draft_text' => self::REDACTED]);

            // Confidences and outcomes stay; the model's summary of the person
            // does not.
            TriageResult::query()->whereIn('ticket_id', $ticketIds)->update(['summary' => null]);

            $tickets = Ticket::query()->whereIn('id', $ticketIds)->update([
                'requester_name' => self::REDACTED,
                'requester_email' => $pseudonym,
                'subject' => self::REDACTED,
                'summary' => null,
            ]);

            $this->recordErasure($ticketIds);

            return ['tickets' => $tickets, 'messages' => $messages, 'files' => $files, 'pseudonym' => $pseudonym];
        });
    }

    /**
     * @param  list<string>  $ticketIds
     */
    private function deleteAttachments(array $ticketIds): int
    {
        $attachments = Attachment::query()
            ->whereIn('message_id', Message::query()->whereIn('ticket_id', $ticketIds)->select('id'))
            ->get();

        foreach ($attachments as $attachment) {
            Storage::delete($attachment->path);
        }

        // Rows go too: a filename alone can identify someone.
        Attachment::query()->whereIn('id', $attachments->pluck('id'))->delete();

        return $attachments->count();
    }

    /**
     * Accountability: an erasure that leaves no trace cannot be demonstrated.
     * The entry names no one — it records that the request was honoured and
     * when.
     *
     * @param  list<string>  $ticketIds
     */
    private function recordErasure(array $ticketIds): void
    {
        foreach ($ticketIds as $ticketId) {
            ActivityLog::create([
                'ticket_id' => $ticketId,
                'user_id' => null,
                'event' => 'requester_erased',
                'payload' => ['reason' => 'gdpr_erasure_request'],
            ]);
        }
    }
}
