<?php

declare(strict_types=1);

use App\Enums\SlaState;
use App\Enums\TicketPriority;
use App\Livewire\Admin\SettingsPage;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\User;
use App\Support\SlaClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| TC-WSP-04 — first-response SLA (FR-3.3)
|--------------------------------------------------------------------------
|
| Due-at is computed from the policy, overdue is flagged, and the first
| response stops the clock.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    SlaPolicy::factory()->forPriority(TicketPriority::P1)->create(['first_response_minutes' => 60]);
    SlaPolicy::factory()->forPriority(TicketPriority::P3)->create(['first_response_minutes' => 480]);
});

function clock(): SlaClock
{
    return app(SlaClock::class);
}

it('computes the deadline from the policy when triage sets a priority (TC-WSP-04)', function () {
    $ticket = Ticket::factory()->create(['priority' => null]);

    expect($ticket->sla_due_at)->toBeNull();

    $ticket->update(['priority' => TicketPriority::P1]);

    expect($ticket->refresh()->sla_due_at?->timestamp)
        ->toBe($ticket->created_at?->copy()->addMinutes(60)->timestamp);
});

it('measures from the ticket’s arrival, not from when it was triaged (FR-3.3)', function () {
    $ticket = Ticket::factory()->create(['priority' => null, 'created_at' => now()->subHours(3)]);

    // Triage running late must not extend the promise: a P1 that sat unlabelled
    // for three hours is already overdue the moment it is classified.
    $ticket->update(['priority' => TicketPriority::P1]);

    expect($ticket->refresh()->sla_due_at?->isPast())->toBeTrue()
        ->and(clock()->stateOf($ticket))->toBe(SlaState::Overdue);
});

it('moves the deadline when the priority is corrected (TC-WSP-04)', function () {
    $ticket = Ticket::factory()->create(['priority' => TicketPriority::P3]);
    $wasDue = $ticket->refresh()->sla_due_at;

    $ticket->update(['priority' => TicketPriority::P1]);

    expect($ticket->refresh()->sla_due_at?->lessThan($wasDue))->toBeTrue();
});

it('leaves the deadline unset when no policy covers the priority (FR-6.2)', function () {
    // P2 and P4 have no policy in this fixture; an admin may legitimately
    // choose not to promise anything for them.
    $ticket = Ticket::factory()->create(['priority' => TicketPriority::P2]);

    expect($ticket->refresh()->sla_due_at)->toBeNull()
        ->and(clock()->stateOf($ticket))->toBe(SlaState::Untracked);
});

it('flags a ticket overdue once the target passes (TC-WSP-04)', function () {
    $ticket = Ticket::factory()->create([
        'priority' => TicketPriority::P1,
        'created_at' => now()->subMinutes(30),
    ]);

    expect(clock()->stateOf($ticket->refresh()))->toBe(SlaState::Running);

    $this->travel(45)->minutes();

    expect(clock()->stateOf($ticket))->toBe(SlaState::Overdue);
});

it('stops the countdown at the first response (TC-WSP-04)', function () {
    $ticket = Ticket::factory()->create([
        'priority' => TicketPriority::P1,
        'created_at' => now()->subMinutes(30),
    ]);
    $ticket->refresh()->update(['first_response_at' => now()]);

    expect(clock()->stateOf($ticket->refresh()))->toBe(SlaState::Met);

    // Still met an hour later: an answered ticket cannot become overdue.
    $this->travel(3)->hours();

    expect(clock()->stateOf($ticket))->toBe(SlaState::Met);
});

it('records a late answer as missed, not overdue (FR-3.3)', function () {
    $ticket = Ticket::factory()->create([
        'priority' => TicketPriority::P1,
        'created_at' => now()->subHours(4),
    ]);
    $ticket->refresh()->update(['first_response_at' => now()]);

    $state = clock()->stateOf($ticket->refresh());

    expect($state)->toBe(SlaState::Missed)
        ->and($state->isBreach())->toBeTrue()
        // Missed is history; only Overdue is still actionable.
        ->and($state->isLive())->toBeFalse();
});

it('does not revive the clock when priority changes after an answer (FR-3.3)', function () {
    $ticket = Ticket::factory()->create([
        'priority' => TicketPriority::P3,
        'created_at' => now()->subHours(2),
    ]);
    $ticket->refresh()->update(['first_response_at' => now()->subHour()]);
    $answeredDueAt = $ticket->refresh()->sla_due_at;

    $ticket->update(['priority' => TicketPriority::P1]);

    expect($ticket->refresh()->sla_due_at?->timestamp)->toBe($answeredDueAt?->timestamp);
});

it('shows a countdown badge on the board, the list and the detail (FR-3.3, S2/S3/S4)', function () {
    $ticket = Ticket::factory()->create([
        'priority' => TicketPriority::P1,
        'created_at' => now()->subHours(4),
    ]);
    $agent = User::factory()->create();

    foreach (['board', 'tickets.index', 'tickets.show'] as $route) {
        $this->actingAs($agent)
            ->get($route === 'tickets.show' ? route($route, $ticket) : route($route))
            ->assertOk()
            ->assertSee(__('workspace.sla.overdue'));
    }
});

it('shows an answered ticket as settled rather than counting (FR-3.3)', function () {
    $ticket = Ticket::factory()->create([
        'priority' => TicketPriority::P1,
        'created_at' => now()->subMinutes(10),
    ]);
    $ticket->refresh()->update(['first_response_at' => now()]);

    $this->actingAs(User::factory()->create())
        ->get(route('tickets.show', $ticket))
        ->assertOk()
        ->assertSee(__('workspace.sla.answered_in_time'))
        ->assertDontSee(__('workspace.sla.due_in'));
});

it('lets an admin retune the targets without touching open tickets (FR-3.3, FR-6.2)', function () {
    $open = Ticket::factory()->create([
        'priority' => TicketPriority::P1,
        'created_at' => now()->subMinutes(10),
    ]);
    $wasDue = $open->refresh()->sla_due_at;

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(SettingsPage::class)
        ->assertSet('slaMinutes.P1', '60')
        ->set('slaMinutes.P1', '15')
        ->call('saveSla')
        ->assertHasNoErrors();

    expect(SlaPolicy::where('priority', TicketPriority::P1)->sole()->first_response_minutes)->toBe(15)
        // An SLA is a promise made when the ticket arrived; retuning the policy
        // must not retroactively declare yesterday's work late.
        ->and($open->refresh()->sla_due_at?->timestamp)->toBe($wasDue?->timestamp);

    // It does apply to whatever arrives next.
    $fresh = Ticket::factory()->create(['priority' => TicketPriority::P1]);
    expect($fresh->refresh()->sla_due_at?->timestamp)
        ->toBe($fresh->created_at?->copy()->addMinutes(15)->timestamp);
});

it('creates a policy for a priority that had none (FR-6.2)', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test(SettingsPage::class)
        ->assertSet('slaMinutes.P2', '')
        ->set('slaMinutes.P2', '120')
        ->call('saveSla')
        ->assertHasNoErrors();

    expect(SlaPolicy::where('priority', TicketPriority::P2)->sole()->first_response_minutes)->toBe(120);
});

it('retracts a target when the field is cleared (FR-6.2)', function () {
    $ticket = Ticket::factory()->create(['priority' => TicketPriority::P1]);
    expect($ticket->refresh()->sla_due_at)->not->toBeNull();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(SettingsPage::class)
        ->set('slaMinutes.P1', '')
        ->call('saveSla')
        ->assertHasNoErrors();

    // Promising nothing for a priority is a valid configuration; new tickets at
    // that priority are simply untracked.
    expect(SlaPolicy::where('priority', TicketPriority::P1)->exists())->toBeFalse()
        ->and(clock()->stateOf(Ticket::factory()->create(['priority' => TicketPriority::P1])->refresh()))
        ->toBe(SlaState::Untracked);
});

it('rejects a non-positive target (FR-6.2)', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test(SettingsPage::class)
        ->set('slaMinutes.P1', '0')
        ->call('saveSla')
        ->assertHasErrors('slaMinutes.P1');

    expect(SlaPolicy::where('priority', TicketPriority::P1)->sole()->first_response_minutes)->toBe(60);
});
