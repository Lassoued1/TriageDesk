<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Mail\CustomerReply;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

/*
|--------------------------------------------------------------------------
| TC-DRA-05 / TC-DRA-08 — the send flow (FR-4.5, FR-4.7)
|--------------------------------------------------------------------------
|
| Sending is the one path that puts text in front of a customer. It records the
| approving agent, appends the thread, and stores the draft/sent pair the
| acceptance rate is built from.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
});

function sendableTicket(): Ticket
{
    $ticket = Ticket::factory()->create([
        'subject' => 'Invoice question',
        'requester_email' => 'anna@example.com',
        'first_response_at' => null,
    ]);

    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'body_text' => 'How do I download my invoice?',
    ]);

    return $ticket;
}

it('sends the reply, appends the thread and records the approver (TC-DRA-05, FR-4.5)', function () {
    $ticket = sendableTicket();
    $draft = ReplyDraft::factory()->for($ticket)->create(['draft_text' => 'Open the billing page.']);
    $agent = User::factory()->create();

    $this->actingAs($agent)
        ->post(route('tickets.reply', $ticket), [
            'body' => 'Open the billing page and click download.',
            'draft_id' => $draft->id,
        ])
        ->assertRedirect();

    Mail::assertQueued(CustomerReply::class, 1);
    Mail::assertQueued(CustomerReply::class, fn (CustomerReply $mail): bool => $mail->hasTo('anna@example.com'));

    $reply = $ticket->messages()->where('kind', MessageKind::AgentReply)->sole();
    expect($reply->body_text)->toBe('Open the billing page and click download.')
        // The thread mirrors the approver, so it is auditable back to a human.
        ->and($reply->author_id)->toBe($agent->id);

    $draft->refresh();
    expect($draft->sent_by)->toBe($agent->id)
        ->and($draft->sent_text)->toBe('Open the billing page and click download.')
        ->and($draft->sent_message_id)->toBe($reply->id);
});

it('stores a high similarity for an unedited send (TC-DRA-08, FR-4.7)', function () {
    $ticket = sendableTicket();
    $text = 'Hello Anna, your invoice is available on the billing page. Kind regards.';
    $draft = ReplyDraft::factory()->for($ticket)->create(['draft_text' => $text]);

    $this->actingAs(User::factory()->create())
        ->post(route('tickets.reply', $ticket), ['body' => $text, 'draft_id' => $draft->id]);

    expect((float) $draft->refresh()->similarity)->toBe(1.0);
});

it('stores a low similarity for a rewritten send (TC-DRA-08, FR-4.7)', function () {
    $ticket = sendableTicket();
    $draft = ReplyDraft::factory()->for($ticket)->create([
        'draft_text' => 'Hello Anna, your invoice is available on the billing page. Kind regards.',
    ]);

    $this->actingAs(User::factory()->create())
        ->post(route('tickets.reply', $ticket), [
            'body' => 'Bonjour Anna, je vous confirme le remboursement sous quatorze jours.',
            'draft_id' => $draft->id,
        ]);

    expect((float) $draft->refresh()->similarity)->toBeLessThan(0.95);
});

it('sends a reply with no draft behind it (FR-4.5)', function () {
    $ticket = sendableTicket();

    $this->actingAs(User::factory()->create())
        ->post(route('tickets.reply', $ticket), ['body' => 'Written from scratch.', 'draft_id' => null])
        ->assertRedirect();

    Mail::assertQueued(CustomerReply::class, 1);
    expect($ticket->messages()->where('kind', MessageKind::AgentReply)->count())->toBe(1)
        ->and(ReplyDraft::count())->toBe(0);
});

it('stamps the first response once and never moves it (FR-3.3)', function () {
    $ticket = sendableTicket();
    $agent = User::factory()->create();

    $this->actingAs($agent)->post(route('tickets.reply', $ticket), ['body' => 'First reply.']);
    $first = $ticket->refresh()->first_response_at;

    expect($first)->not->toBeNull();

    $this->travel(5)->minutes();
    $this->actingAs($agent)->post(route('tickets.reply', $ticket), ['body' => 'Second reply.']);

    expect($ticket->refresh()->first_response_at?->timestamp)->toBe($first?->timestamp);
});

it('logs the send in the activity trail (FR-3.5)', function () {
    $ticket = sendableTicket();
    $agent = User::factory()->create();

    $this->actingAs($agent)->post(route('tickets.reply', $ticket), ['body' => 'Done.']);

    $activity = $ticket->activities()->where('event', 'reply_sent')->sole();
    expect($activity->user_id)->toBe($agent->id);
});

it('rejects an empty reply (FR-4.5)', function () {
    $ticket = sendableTicket();

    $this->actingAs(User::factory()->create())
        ->post(route('tickets.reply', $ticket), ['body' => ''])
        ->assertSessionHasErrors('body');

    Mail::assertNothingQueued();
    expect($ticket->messages()->where('kind', MessageKind::AgentReply)->count())->toBe(0);
});

it('ignores a draft belonging to another ticket rather than losing the reply (FR-4.5)', function () {
    $ticket = sendableTicket();
    $foreign = ReplyDraft::factory()->create(['draft_text' => 'Someone else’s draft.']);

    $this->actingAs(User::factory()->create())
        ->post(route('tickets.reply', $ticket), ['body' => 'My reply.', 'draft_id' => $foreign->id])
        ->assertRedirect();

    Mail::assertQueued(CustomerReply::class, 1);
    expect($foreign->refresh()->sent_by)->toBeNull()
        ->and($foreign->sent_text)->toBeNull();
});

it('forbids a guest from sending (TC-SEC-01, §6.7)', function () {
    $ticket = sendableTicket();

    $this->actingAs(User::factory()->guest()->create())
        ->post(route('tickets.reply', $ticket), ['body' => 'Should not go out.'])
        ->assertForbidden();

    Mail::assertNothingQueued();
    expect($ticket->messages()->where('kind', MessageKind::AgentReply)->count())->toBe(0);
});

it('shows the sent reply in the thread (S4)', function () {
    $ticket = sendableTicket();
    $agent = User::factory()->create();

    $this->actingAs($agent)->post(route('tickets.reply', $ticket), ['body' => 'Your invoice is attached.']);

    $this->actingAs($agent)
        ->get(route('tickets.show', $ticket))
        ->assertOk()
        ->assertSee('Your invoice is attached.')
        ->assertSee(__('workspace.draft.sent'));
});
