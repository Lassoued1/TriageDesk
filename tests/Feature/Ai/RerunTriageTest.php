<?php

declare(strict_types=1);

use App\Ai\ClaudeGateway;
use App\Ai\CostCalculator;
use App\Ai\FakeClaudeGateway;
use App\Ai\LoggingClaudeGateway;
use App\Enums\TicketPriority;
use App\Enums\TriageOutcome;
use App\Enums\UserRole;
use App\Livewire\Workspace\TicketDetail;
use App\Models\AiCall;
use App\Models\Category;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TriageResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| TC-TRI-06 — manual re-run of triage (FR-2.5)
|--------------------------------------------------------------------------
|
| The queue is sync in tests, so a dispatched re-run completes inline and we can
| assert that it replaced the labels and logged a fresh call.
|
*/

uses(RefreshDatabase::class);

/**
 * Bind a scripted gateway behind the logging decorator, so re-runs write
 * ai_calls rows exactly as production does.
 *
 * @param  array<string, mixed>  $answer
 */
function bindTriage(array $answer): void
{
    $fake = (new FakeClaudeGateway)->alwaysReturn($answer);

    app()->instance(ClaudeGateway::class, new LoggingClaudeGateway($fake, app(CostCalculator::class)));
}

/**
 * @return array<string, mixed>
 */
function answer(string $category, string $priority, float $confidence = 0.95): array
{
    return [
        'category' => ['value' => $category, 'confidence' => $confidence],
        'priority' => ['value' => $priority, 'confidence' => $confidence],
        'sentiment' => ['value' => 'neutral', 'confidence' => $confidence],
        'language' => ['value' => 'en', 'confidence' => $confidence],
        'summary' => 'Customer reports a duplicate charge.',
    ];
}

function triagedTicket(): Ticket
{
    $ticket = Ticket::factory()->create(['priority' => TicketPriority::P4]);
    Message::factory()->create(['ticket_id' => $ticket->id, 'body_text' => 'I was charged twice.']);

    return $ticket;
}

it('replaces the labels and logs a new call on re-run (TC-TRI-06, FR-2.5)', function () {
    Category::factory()->create(['slug' => 'billing', 'active' => true]);
    $billing = Category::sole();
    bindTriage(answer('billing', 'P1'));

    $ticket = triagedTicket();

    Livewire::actingAs(User::factory()->create(['role' => UserRole::Agent]))
        ->test(TicketDetail::class, ['ticket' => $ticket])
        ->call('rerunTriage');

    $ticket->refresh();

    expect($ticket->priority)->toBe(TicketPriority::P1)
        ->and($ticket->category_id)->toBe($billing->id)
        ->and($ticket->summary)->toBe('Customer reports a duplicate charge.')
        // A fresh audit trail: one triage_results row and one ai_calls row.
        ->and(TriageResult::count())->toBe(1)
        ->and(TriageResult::sole()->outcome)->toBe(TriageOutcome::Applied)
        ->and(AiCall::count())->toBe(1);
});

it('replaces rather than layers when run twice (TC-TRI-06, NFR-2)', function () {
    Category::factory()->create(['slug' => 'billing', 'active' => true]);
    Category::factory()->create(['slug' => 'technical', 'active' => true]);
    $ticket = triagedTicket();
    $agent = User::factory()->create(['role' => UserRole::Agent]);

    bindTriage(answer('billing', 'P1'));
    Livewire::actingAs($agent)->test(TicketDetail::class, ['ticket' => $ticket])->call('rerunTriage');

    bindTriage(answer('technical', 'P3'));
    Livewire::actingAs($agent)->test(TicketDetail::class, ['ticket' => $ticket])->call('rerunTriage');

    $ticket->refresh();

    expect($ticket->priority)->toBe(TicketPriority::P3)
        ->and($ticket->category_id)->toBe(Category::where('slug', 'technical')->value('id'))
        // Two runs, two audit rows — the ticket carries only the latest labels.
        ->and(TriageResult::count())->toBe(2)
        ->and(AiCall::count())->toBe(2);
});

it('audits who re-ran triage (FR-3.5)', function () {
    Category::factory()->create(['slug' => 'billing', 'active' => true]);
    bindTriage(answer('billing', 'P2'));

    $ticket = triagedTicket();
    $agent = User::factory()->create(['role' => UserRole::Agent]);

    Livewire::actingAs($agent)
        ->test(TicketDetail::class, ['ticket' => $ticket])
        ->call('rerunTriage');

    $activity = $ticket->activities()->where('event', 'triage_rerun')->sole();

    expect($activity->user_id)->toBe($agent->id);
});

it('forbids a guest from re-running triage (TC-SEC-01, FR-6.1)', function () {
    Category::factory()->create(['slug' => 'billing', 'active' => true]);
    bindTriage(answer('billing', 'P1'));

    $ticket = triagedTicket();
    $before = $ticket->priority;

    Livewire::actingAs(User::factory()->create(['role' => UserRole::Guest]))
        ->test(TicketDetail::class, ['ticket' => $ticket])
        ->call('rerunTriage')
        ->assertForbidden();

    expect($ticket->refresh()->priority)->toBe($before)
        ->and(AiCall::count())->toBe(0);
});

it('exposes the re-run endpoint listed in §6.5 (FR-2.5)', function () {
    Category::factory()->create(['slug' => 'billing', 'active' => true]);
    bindTriage(answer('billing', 'P1'));

    $ticket = triagedTicket();

    $this->actingAs(User::factory()->create(['role' => UserRole::Agent]))
        ->post(route('tickets.triage', $ticket))
        ->assertRedirect();

    expect($ticket->refresh()->priority)->toBe(TicketPriority::P1)
        ->and(AiCall::count())->toBe(1);
});

it('refuses the re-run endpoint to a guest (TC-SEC-01, FR-6.1)', function () {
    $ticket = triagedTicket();

    $this->actingAs(User::factory()->create(['role' => UserRole::Guest]))
        ->post(route('tickets.triage', $ticket))
        ->assertForbidden();

    expect(AiCall::count())->toBe(0);
});
