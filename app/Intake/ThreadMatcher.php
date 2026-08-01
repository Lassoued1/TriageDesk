<?php

declare(strict_types=1);

namespace App\Intake;

use App\Enums\TicketStatus;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Support\Str;

/**
 * Threading matcher (FR-1.4): decides whether an inbound email is a reply to an
 * existing conversation or the start of a new one.
 *
 * Two signals, strongest first:
 *  1. Headers — the email's `In-Reply-To` / `References` point at a message-id we
 *     already stored. This is authoritative (TC-INT-05) and can revive any
 *     ticket, closed included.
 *  2. Subject token — the normalized subject (reply/forward prefixes stripped)
 *     matches a non-closed ticket from the *same requester* (TC-INT-06). This is
 *     a heuristic, so it is scoped by email address and never touches a closed
 *     ticket, to avoid cross-conversation collisions.
 *
 * No match → the caller opens a new ticket.
 */
final class ThreadMatcher
{
    public function match(InboundEmail $email): ?Ticket
    {
        return $this->matchByHeaders($email) ?? $this->matchBySubject($email);
    }

    private function matchByHeaders(InboundEmail $email): ?Ticket
    {
        $candidates = array_values(array_filter([
            $email->inReplyTo,
            ...$email->references,
        ]));

        if ($candidates === []) {
            return null;
        }

        return Message::query()
            ->whereIn('message_id_header', $candidates)
            ->latest()
            ->first()?->ticket;
    }

    private function matchBySubject(InboundEmail $email): ?Ticket
    {
        $token = self::normalizeSubject($email->subject);

        if ($token === '') {
            return null;
        }

        return Ticket::query()
            ->where('requester_email', $email->fromEmail)
            ->where('status', '!=', TicketStatus::Closed->value)
            ->latest()
            ->get()
            ->first(fn (Ticket $ticket): bool => self::normalizeSubject($ticket->subject) === $token);
    }

    /**
     * Reduce a subject to its matching token: strip leading reply/forward
     * prefixes (repeated, any of several languages), collapse whitespace and
     * lower-case. Blank subjects normalize to an empty string, which never
     * matches — a missing subject must not thread onto anything.
     */
    public static function normalizeSubject(string $subject): string
    {
        $subject = trim($subject);

        do {
            $before = $subject;
            $subject = preg_replace(
                '/^\s*(re|fwd|fw|aw|wg|tr|sv|rép)(\[\d+\])?\s*:\s*/iu',
                '',
                $subject
            ) ?? $subject;
        } while ($subject !== $before);

        return Str::of($subject)->squish()->lower()->value();
    }
}
