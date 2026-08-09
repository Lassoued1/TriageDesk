<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Enums\MessageKind;
use App\Mail\CustomerReply;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Similarity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

/**
 * POST /tickets/{ticket}/reply — the only path that puts text in front of a
 * customer (§6.5, FR-4.5).
 *
 * Invariant #1 lives here. The authenticated agent is recorded as `sent_by`
 * before anything leaves the building, and the thread message mirrors them as
 * its author, so a sent reply is always traceable to the human who approved it.
 * There is no auto-send: no job, listener or command reaches this code
 * (TC-DRA-06), and the database refuses a draft with sent_text and no approver.
 *
 * Order matters: the thread row and the draft record are committed first, then
 * the mail is queued. A provider failure is then a retry, not a reply the
 * customer received with nothing in the audit trail.
 */
final class SendReplyController extends Controller
{
    public function __invoke(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize(Capability::SendReply->value);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:20000'],
            'draft_id' => ['nullable', 'string', 'exists:reply_drafts,id'],
        ]);

        $approver = $this->approver($request);
        $draft = $this->draftFor($ticket, $validated['draft_id'] ?? null);

        $reply = DB::transaction(function () use ($ticket, $draft, $validated, $approver): Message {
            $reply = $ticket->messages()->create([
                'kind' => MessageKind::AgentReply,
                'author_id' => $approver->id,
                'body_text' => $validated['body'],
            ]);

            // FR-4.7: the draft/sent pair and their distance are the raw data
            // behind the acceptance rate, and they only exist at this moment.
            $draft?->update([
                'sent_text' => $validated['body'],
                'sent_by' => $approver->id,
                'sent_message_id' => $reply->id,
                'similarity' => Similarity::between($draft->draft_text, $validated['body']),
            ]);

            // The only point at which a first response can be known (FR-3.3);
            // never moved once set.
            if ($ticket->first_response_at === null) {
                $ticket->update(['first_response_at' => $reply->created_at]);
            }

            $ticket->activities()->create([
                'user_id' => $approver->id,
                'event' => 'reply_sent',
                'payload' => ['message_id' => $reply->id, 'draft_id' => $draft?->id],
            ]);

            return $reply;
        });

        Mail::to($ticket->requester_email)->queue(new CustomerReply($reply));

        return back()->with('reply-sent', __('workspace.draft.sent'));
    }

    /**
     * The draft this reply came from, when it belongs to this ticket.
     *
     * A draft id from another ticket is ignored rather than rejected: the reply
     * is legitimate, it simply is not attributable to that draft, and refusing
     * the send would lose the agent's text over a bookkeeping detail.
     */
    private function draftFor(Ticket $ticket, ?string $draftId): ?ReplyDraft
    {
        if ($draftId === null) {
            return null;
        }

        return ReplyDraft::query()
            ->where('id', $draftId)
            ->where('ticket_id', $ticket->id)
            ->first();
    }

    private function approver(Request $request): User
    {
        $user = $request->user();

        // Unreachable behind auth + the SendReply gate; asserted rather than
        // assumed, because this id is what makes the send accountable.
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
