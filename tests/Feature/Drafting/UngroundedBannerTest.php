<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Models\Article;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| TC-DRA-07 — the ungrounded banner (FR-4.6)
|--------------------------------------------------------------------------
|
| A draft written with no matching article is still produced, but it is marked
| "verify before sending". The flag half is asserted with the stream
| (StreamDraftTest); this covers what the agent actually sees.
|
*/

uses(RefreshDatabase::class);

function bannerTicket(): Ticket
{
    $ticket = Ticket::factory()->create(['subject' => 'Parcel delayed', 'language' => 'en']);

    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'body_text' => 'Where is my parcel?',
    ]);

    return $ticket;
}

it('warns the agent when a draft is ungrounded (TC-DRA-07, FR-4.6)', function () {
    $ticket = bannerTicket();
    ReplyDraft::factory()->ungrounded()->for($ticket)->create(['draft_text' => 'I will look into this.']);

    $this->actingAs(User::factory()->create())
        ->get(route('tickets.show', $ticket))
        ->assertOk()
        ->assertSee(__('workspace.draft.ungrounded_title'))
        ->assertSee(__('workspace.draft.ungrounded_body'));
});

it('does not warn when the draft was grounded in an article (FR-4.6)', function () {
    $ticket = bannerTicket();
    $draft = ReplyDraft::factory()->for($ticket)->create(['draft_text' => 'Here is the refund policy.']);
    $draft->citations()->create([
        'article_id' => Article::factory()->create()->id,
        'article_title' => 'Refund policy',
        'rank' => 1,
        'score' => 0.71,
    ]);

    $response = $this->actingAs(User::factory()->create())->get(route('tickets.show', $ticket));

    // The banner markup is always in the DOM — Alpine toggles it — so the
    // assertion is on the flag the panel is initialised with, not on absence.
    $response->assertOk()
        ->assertSee('Refund policy')
        ->assertSee('initialGrounded: true')
        ->assertDontSee('initialGrounded: false');
});

it('initialises the panel as ungrounded for an ungrounded draft (TC-DRA-07)', function () {
    $ticket = bannerTicket();
    ReplyDraft::factory()->ungrounded()->for($ticket)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('tickets.show', $ticket))
        ->assertSee('initialGrounded: false');
});

it('shows no banner state before any draft exists (FR-4.6)', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('tickets.show', bannerTicket()))
        ->assertOk()
        // hasDraft false keeps the banner hidden: an absent draft is not an
        // unverified one.
        ->assertSee('hasDraft: false');
});
