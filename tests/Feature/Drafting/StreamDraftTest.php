<?php

declare(strict_types=1);

use App\Ai\ClaudeGateway;
use App\Ai\CostCalculator;
use App\Ai\Exceptions\RateLimitedException;
use App\Ai\FakeClaudeGateway;
use App\Ai\LoggingClaudeGateway;
use App\Enums\MessageKind;
use App\Models\AiCall;
use App\Models\Article;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| TC-DRA-03 — streamed reply draft (FR-4.3, §6.5)
|--------------------------------------------------------------------------
|
| POST /tickets/{id}/drafts answers text/event-stream with delta → citations →
| done, and persists exactly one draft. The endpoint drafts only: no code path
| here can put a message in front of a customer (invariant #1).
|
*/

uses(RefreshDatabase::class);

/**
 * @param  list<string>  $deltas
 */
function fakeDrafting(array $deltas): FakeClaudeGateway
{
    $fake = (new FakeClaudeGateway)->willStream($deltas);

    app()->instance(ClaudeGateway::class, new LoggingClaudeGateway($fake, app(CostCalculator::class)));

    return $fake;
}

function draftableTicket(string $body = 'How do I download my invoice?'): Ticket
{
    $ticket = Ticket::factory()->create(['subject' => 'Invoice question', 'language' => 'en']);

    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'body_text' => $body,
    ]);

    return $ticket;
}

/**
 * @return list<array{event: string, data: array<string, mixed>}>
 */
function sseFrames(string $body): array
{
    $frames = [];

    foreach (preg_split('/\n\n/', trim($body)) ?: [] as $frame) {
        if (! preg_match('/^event: (.+)\ndata: (.+)$/s', trim($frame), $m)) {
            continue;
        }

        $frames[] = ['event' => $m[1], 'data' => json_decode($m[2], true)];
    }

    return $frames;
}

it('streams delta then citations then done (TC-DRA-03, FR-4.3)', function () {
    Article::factory()->create([
        'title' => 'Invoice download',
        'body_md' => 'Open the billing page to download an invoice.',
    ]);
    fakeDrafting(['Hello, ', 'here is how ', 'to download it.']);

    $response = $this->actingAs(User::factory()->create())
        ->post(route('tickets.drafts.stream', draftableTicket('invoice download billing')));

    $response->assertOk()->assertHeader('content-type', 'text/event-stream; charset=UTF-8');

    $frames = sseFrames($response->streamedContent());
    $events = array_column($frames, 'event');

    // The published contract (§6.5): every delta, then citations, then done.
    expect($events)->toBe(['delta', 'delta', 'delta', 'citations', 'done'])
        ->and(array_column(array_slice($frames, 0, 3), 'data'))
        ->toBe([['text' => 'Hello, '], ['text' => 'here is how '], ['text' => 'to download it.']]);
});

it('persists exactly one draft with its citations (TC-DRA-03, FR-4.2)', function () {
    $article = Article::factory()->create([
        'title' => 'Invoice download',
        'body_md' => 'Open the billing page to download an invoice.',
    ]);
    fakeDrafting(['Hello, ', 'here it is.']);

    $response = $this->actingAs(User::factory()->create())
        ->post(route('tickets.drafts.stream', draftableTicket('invoice download billing')));
    $frames = sseFrames($response->streamedContent());

    $draft = ReplyDraft::sole();
    expect($draft->draft_text)->toBe('Hello, here it is.')
        ->and($draft->grounded)->toBeTrue()
        // Drafting never sends: the approver column stays empty (invariant #1).
        ->and($draft->sent_by)->toBeNull()
        ->and($draft->sent_text)->toBeNull()
        // The row links to the ai_calls entry the streamed call wrote (FR-2.4).
        ->and($draft->ai_call_id)->toBe(AiCall::sole()->id);

    $citations = end($frames)['event'] === 'done' ? $frames[count($frames) - 2]['data'] : [];
    expect($citations['articles'][0]['id'])->toBe($article->id)
        ->and($citations['articles'][0]['title'])->toBe('Invoice download')
        ->and($draft->citations()->sole()->article_id)->toBe($article->id);
});

it('reports grounded=false when nothing was retrieved (TC-DRA-07, FR-4.6)', function () {
    Article::factory()->create(['title' => 'Shipping delays', 'body_md' => 'Parcels can be delayed.']);
    fakeDrafting(['I will look into this.']);

    $response = $this->actingAs(User::factory()->create())
        ->post(route('tickets.drafts.stream', draftableTicket('My SEPA mandate was rejected')));

    $frames = sseFrames($response->streamedContent());
    $done = end($frames);

    expect($done['event'])->toBe('done')
        ->and($done['data']['grounded'])->toBeFalse()
        ->and(ReplyDraft::sole()->grounded)->toBeFalse();
});

it('ends the stream with an error event when the provider fails (§6.5)', function () {
    $fake = (new FakeClaudeGateway)->willThrowOnStream(new RateLimitedException('slow down'));
    app()->instance(ClaudeGateway::class, new LoggingClaudeGateway($fake, app(CostCalculator::class)));

    $response = $this->actingAs(User::factory()->create())
        ->post(route('tickets.drafts.stream', draftableTicket()));

    $frames = sseFrames($response->streamedContent());

    expect($frames)->toHaveCount(1)
        ->and($frames[0]['event'])->toBe('error')
        ->and($frames[0]['data'])->toBe(['code' => 'rate_limited', 'retryable' => true])
        // A failed draft leaves nothing half-saved, but is still costed.
        ->and(ReplyDraft::count())->toBe(0)
        ->and(AiCall::sole()->error_code)->toBe('rate_limited');
});

it('replaces the citations when a draft is regenerated (FR-4.2)', function () {
    Article::factory()->create([
        'title' => 'Invoice download',
        'body_md' => 'Open the billing page to download an invoice.',
    ]);
    fakeDrafting(['First draft.'])->willStream(['Second draft.']);

    $ticket = draftableTicket('invoice download billing');
    $agent = User::factory()->create();

    $this->actingAs($agent)->post(route('tickets.drafts.stream', $ticket))->streamedContent();
    $this->actingAs($agent)->post(route('tickets.drafts.stream', $ticket))->streamedContent();

    // Two drafts, each with its own citations — regenerating does not rewrite
    // the record of what grounded the earlier one.
    expect(ReplyDraft::count())->toBe(2)
        ->and($ticket->latestReplyDraft()->first()?->draft_text)->toBe('Second draft.')
        ->and($ticket->latestReplyDraft()->first()?->citations()->count())->toBe(1);
});

it('forbids guests from generating a draft (TC-SEC-01, §6.7)', function () {
    fakeDrafting(['should not run']);

    $this->actingAs(User::factory()->guest()->create())
        ->post(route('tickets.drafts.stream', draftableTicket()))
        ->assertForbidden();

    expect(ReplyDraft::count())->toBe(0)
        ->and(AiCall::count())->toBe(0);
});

it('shows the draft panel and its citations on the ticket page (S4)', function () {
    $ticket = draftableTicket();
    $draft = ReplyDraft::factory()->for($ticket)->create(['draft_text' => 'Bonjour Madame Muster,']);
    $draft->citations()->create([
        'article_id' => Article::factory()->create()->id,
        'article_title' => 'Refund policy',
        'rank' => 1,
        'score' => 0.812,
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('tickets.show', $ticket))
        ->assertOk()
        ->assertSee(__('workspace.draft.title'))
        ->assertSee('Bonjour Madame Muster,')
        ->assertSee('Refund policy')
        // The HITL promise is on screen, not just in the code.
        ->assertSee(__('workspace.draft.hitl_note'));
});

it('hides the draft panel from guests (§6.7)', function () {
    $this->actingAs(User::factory()->guest()->create())
        ->get(route('tickets.show', draftableTicket()))
        ->assertOk()
        ->assertDontSee(__('workspace.draft.generate'));
});
