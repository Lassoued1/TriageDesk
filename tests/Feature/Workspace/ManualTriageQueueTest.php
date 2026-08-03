<?php

declare(strict_types=1);

use App\Enums\TicketPriority;
use App\Enums\TriageOutcome;
use App\Enums\UserRole;
use App\Livewire\Workspace\ManualTriageQueue;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TriageResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| S5 manual triage queue (FR-1.5 / FR-2.3)
|--------------------------------------------------------------------------
|
| The screen TC-INT-07 and TC-TRI-04 route tickets into: it must list exactly
| the flagged tickets, explain why each is there, highlight the weak field, and
| let an agent finish the job by hand.
|
*/

uses(RefreshDatabase::class);

function queueAgent(): User
{
    return User::factory()->create(['role' => UserRole::Agent]);
}

it('lists only tickets flagged for manual triage (FR-1.5)', function () {
    $flagged = Ticket::factory()->create(['subject' => 'Needs a human', 'needs_manual_triage' => true]);
    $triaged = Ticket::factory()->create(['subject' => 'Already labelled', 'needs_manual_triage' => false]);

    Livewire::actingAs(queueAgent())
        ->test(ManualTriageQueue::class)
        ->assertSee($flagged->subject)
        ->assertDontSee($triaged->subject);
});

it('shows the low-confidence suggestion with its scores (FR-2.3)', function () {
    config()->set('ai.confidence_threshold', 0.70);
    $ticket = Ticket::factory()->create(['needs_manual_triage' => true]);

    TriageResult::factory()->create([
        'ticket_id' => $ticket->id,
        'outcome' => TriageOutcome::LowConfidence,
        'category_value' => 'billing',
        'category_confidence' => 0.95,
        'priority_value' => 'P2',
        'priority_confidence' => 0.40,
        'min_confidence' => 0.40,
    ]);

    Livewire::actingAs(queueAgent())
        ->test(ManualTriageQueue::class)
        // The weak field's score is rendered so the agent sees what to check.
        ->assertSee('0.40')
        ->assertSee('0.95')
        ->assertSee(__('workspace.triage_queue.outcome.low_confidence'));
});

it('explains a ticket that has no usable suggestion (TC-INT-07, FR-1.5)', function () {
    $ticket = Ticket::factory()->create(['needs_manual_triage' => true]);
    TriageResult::factory()->create([
        'ticket_id' => $ticket->id,
        'outcome' => TriageOutcome::Failed,
        'category_value' => null,
        'priority_value' => null,
        'min_confidence' => null,
    ]);

    Livewire::actingAs(queueAgent())
        ->test(ManualTriageQueue::class)
        ->assertSee(__('workspace.triage_queue.no_suggestion'))
        ->assertSee(__('workspace.triage_queue.outcome.failed'));
});

it('pre-selects the model suggestion so an agent can confirm it in one click (FR-2.3)', function () {
    $category = Category::factory()->create(['slug' => 'billing', 'active' => true]);
    $ticket = Ticket::factory()->create(['needs_manual_triage' => true]);

    TriageResult::factory()->create([
        'ticket_id' => $ticket->id,
        'outcome' => TriageOutcome::LowConfidence,
        'category_value' => 'billing',
        'priority_value' => 'P2',
        'min_confidence' => 0.40,
    ]);

    Livewire::actingAs(queueAgent())
        ->test(ManualTriageQueue::class)
        ->assertSet("labels.{$ticket->id}.category", $category->id)
        ->assertSet("labels.{$ticket->id}.priority", 'P2');
});

it('applies manual labels, clears the flag and audits it (FR-2.3, FR-3.5)', function () {
    $category = Category::factory()->create(['active' => true]);
    $ticket = Ticket::factory()->create(['needs_manual_triage' => true, 'priority' => null]);
    $user = queueAgent();

    Livewire::actingAs($user)
        ->test(ManualTriageQueue::class)
        ->set("labels.{$ticket->id}.category", $category->id)
        ->set("labels.{$ticket->id}.priority", TicketPriority::P1->value)
        ->call('applyLabels', $ticket->id)
        ->assertHasNoErrors();

    $ticket->refresh();
    expect($ticket->needs_manual_triage)->toBeFalse()
        ->and($ticket->category_id)->toBe($category->id)
        ->and($ticket->priority)->toBe(TicketPriority::P1);

    $activity = $ticket->activities()->sole();
    expect($activity->event)->toBe('manually_triaged')
        ->and($activity->user_id)->toBe($user->id);
});

it('keeps the ticket queued when the labels are incomplete (FR-2.3)', function () {
    $ticket = Ticket::factory()->create(['needs_manual_triage' => true]);

    Livewire::actingAs(queueAgent())
        ->test(ManualTriageQueue::class)
        ->set("labels.{$ticket->id}.category", '')
        ->set("labels.{$ticket->id}.priority", '')
        ->call('applyLabels', $ticket->id)
        ->assertHasErrors('labels.'.$ticket->id);

    expect($ticket->refresh()->needs_manual_triage)->toBeTrue();
});

it('forbids a guest from applying labels (TC-SEC-01, FR-6.1)', function () {
    $category = Category::factory()->create(['active' => true]);
    $ticket = Ticket::factory()->create(['needs_manual_triage' => true]);

    Livewire::actingAs(User::factory()->create(['role' => UserRole::Guest]))
        ->test(ManualTriageQueue::class)
        ->set("labels.{$ticket->id}.category", $category->id)
        ->set("labels.{$ticket->id}.priority", TicketPriority::P1->value)
        ->call('applyLabels', $ticket->id)
        ->assertForbidden();

    expect($ticket->refresh()->needs_manual_triage)->toBeTrue();
});
