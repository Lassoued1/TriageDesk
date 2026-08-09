<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Jobs\TriageTicket;
use App\Mail\CustomerReply;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| TC-DRA-06 — HITL is absolute (invariant #1, FR-4.5)
|--------------------------------------------------------------------------
|
| No code path may put a customer-facing message out without an approving user
| id. This is asserted three ways, because one alone is not enough: the shape
| of the code (only the send controller can mail a customer), its behaviour
| (intake and triage send nothing), and the database (a sent draft without an
| approver is rejected outright).
|
| This test must never be weakened (CLAUDE.md).
|
*/

uses(RefreshDatabase::class);

// ---------------------------------------------------------------- structure

arch('only the send controller mails a customer (TC-DRA-06)')
    ->expect(CustomerReply::class)
    ->toOnlyBeUsedIn('App\Http\Controllers\SendReplyController');

arch('the Mail facade is confined to the send controller (TC-DRA-06)')
    ->expect('Illuminate\Support\Facades\Mail')
    ->toOnlyBeUsedIn('App\Http\Controllers\SendReplyController');

// ---------------------------------------------------------------- behaviour

it('sends nothing while a ticket is intaken and triaged (TC-DRA-06)', function () {
    Mail::fake();

    $ticket = Ticket::factory()->create();
    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'body_text' => 'My invoice is wrong.',
    ]);

    // The whole automated pipeline, run for real: nothing in it may reach a
    // customer without a human.
    TriageTicket::dispatchSync($ticket->id);

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

it('never records sent text without an approver through the application (TC-DRA-06)', function () {
    $draft = ReplyDraft::factory()->create();

    // Every draft the drafting pipeline writes is unapproved by construction.
    expect($draft->sent_by)->toBeNull()
        ->and($draft->sent_text)->toBeNull()
        ->and(ReplyDraft::query()->whereNotNull('sent_text')->whereNull('sent_by')->count())->toBe(0);
});

it('has no agent reply without an author anywhere in the thread (TC-DRA-06)', function () {
    Mail::fake();

    $ticket = Ticket::factory()->create();
    $agent = User::factory()->create();

    $this->actingAs($agent)->post(route('tickets.reply', $ticket), ['body' => 'Approved and sent.']);

    // An agent_reply with a null author would be a message no human owns.
    $orphans = Message::query()
        ->where('kind', MessageKind::AgentReply->value)
        ->whereNull('author_id')
        ->count();

    expect($orphans)->toBe(0)
        ->and($ticket->messages()->where('kind', MessageKind::AgentReply)->sole()->author_id)
        ->toBe($agent->id);
});

// ----------------------------------------------------------------- database

it('refuses sent text with no approver at the database level (TC-DRA-06)', function () {
    // The last line of defence: even a raw INSERT that bypasses the
    // application cannot record a send without the human who approved it.
    DB::table('reply_drafts')->insert([
        'id' => (string) Str::ulid(),
        'ticket_id' => Ticket::factory()->create()->id,
        'draft_text' => 'Here is your refund.',
        'sent_text' => 'Here is your refund.',
        'sent_by' => null,
    ]);
})->throws(QueryException::class);

it('refuses to blank the approver on an already-sent draft (TC-DRA-06)', function () {
    $draft = ReplyDraft::factory()->sent()->create();

    // Erasing the approver after the fact is the same violation as never
    // recording one.
    DB::table('reply_drafts')->where('id', $draft->id)->update(['sent_by' => null]);
})->throws(QueryException::class);
