<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Workspace\TicketDetail;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Ticket detail — thread, internal notes, assignment, activity log
| (TC-WSP-03 / TC-WSP-06, FR-3.2 / FR-3.5)
|--------------------------------------------------------------------------
*/

uses(RefreshDatabase::class);

function agent(): User
{
    return User::factory()->create(['role' => UserRole::Agent]);
}

it('shows the conversation thread oldest-first (TC-WSP-03, FR-3.2)', function () {
    $ticket = Ticket::factory()->create();
    Message::factory()->create(['ticket_id' => $ticket->id, 'body_text' => 'FIRST customer message', 'created_at' => now()->subHour()]);
    Message::factory()->agentReply()->create(['ticket_id' => $ticket->id, 'body_text' => 'SECOND agent reply', 'created_at' => now()]);

    $this->actingAs(agent());

    Livewire::test(TicketDetail::class, ['ticket' => $ticket])
        ->assertSeeInOrder(['FIRST customer message', 'SECOND agent reply']);
});

it('keeps internal notes out of the customer-facing set (TC-WSP-03, FR-3.2)', function () {
    $ticket = Ticket::factory()->create();
    Message::factory()->create(['ticket_id' => $ticket->id, 'body_text' => 'visible to customer']);
    $note = Message::factory()->internalNote()->create(['ticket_id' => $ticket->id, 'body_text' => 'secret internal note']);

    $customerFacing = Message::customerFacing()->where('ticket_id', $ticket->id)->pluck('id');

    expect($customerFacing)->not->toContain($note->id)
        ->and($customerFacing)->toHaveCount(1);
});

it('lets an agent add an internal note; a guest cannot (TC-WSP-03, FR-3.2 / FR-6.1)', function () {
    $ticket = Ticket::factory()->create();
    $agent = agent();

    Livewire::actingAs($agent)
        ->test(TicketDetail::class, ['ticket' => $ticket])
        ->set('note', 'Investigating with the billing team')
        ->call('addNote')
        ->assertHasNoErrors();

    $note = $ticket->messages()->where('kind', MessageKind::InternalNote->value)->sole();
    expect($note->body_text)->toContain('Investigating')
        ->and($note->author_id)->toBe($agent->id);

    // The note is never part of what could be sent to the customer.
    expect(Message::customerFacing()->where('ticket_id', $ticket->id)->count())->toBe(0);

    Livewire::actingAs(User::factory()->guest()->create())
        ->test(TicketDetail::class, ['ticket' => $ticket])
        ->set('note', 'sneaky guest note')
        ->call('addNote')
        ->assertForbidden();

    expect($ticket->messages()->where('kind', MessageKind::InternalNote->value)->count())->toBe(1);
});

it('renders the triage panel as untriaged for a fresh ticket (TC-WSP-03, FR-3.2)', function () {
    $ticket = Ticket::factory()->create();

    $this->actingAs(agent());

    Livewire::test(TicketDetail::class, ['ticket' => $ticket])
        ->assertSee(__('workspace.detail.not_triaged'));
});

it('logs a status change to the activity log (TC-WSP-06, FR-3.5)', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::New]);
    $agent = agent();

    Livewire::actingAs($agent)
        ->test(TicketDetail::class, ['ticket' => $ticket])
        ->set('statusValue', TicketStatus::Open->value);

    expect($ticket->fresh()->status)->toBe(TicketStatus::Open);

    $log = $ticket->activities()->where('event', 'status_changed')->sole();
    expect($log->payload['from'])->toBe('new')
        ->and($log->payload['to'])->toBe('open')
        ->and($log->user_id)->toBe($agent->id);
});

it('logs assignment and unassignment (TC-WSP-06, FR-3.5)', function () {
    $ticket = Ticket::factory()->create();
    $agent = agent();

    // Self-assign.
    Livewire::actingAs($agent)
        ->test(TicketDetail::class, ['ticket' => $ticket])
        ->call('assignToMe');

    expect($ticket->fresh()->assignee_id)->toBe($agent->id);
    $assigned = $ticket->activities()->where('event', 'assigned')->sole();
    expect($assigned->payload['to'])->toBe($agent->id);

    // Unassign via the select.
    Livewire::actingAs($agent)
        ->test(TicketDetail::class, ['ticket' => $ticket->fresh()])
        ->set('assigneeId', '');

    expect($ticket->fresh()->assignee_id)->toBeNull();
    expect($ticket->activities()->where('event', 'unassigned')->count())->toBe(1);
});

it('forbids a guest from changing status (TC-SEC-01, FR-6.1)', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::New]);

    Livewire::actingAs(User::factory()->guest()->create())
        ->test(TicketDetail::class, ['ticket' => $ticket])
        ->set('statusValue', TicketStatus::Open->value)
        ->assertForbidden();

    expect($ticket->fresh()->status)->toBe(TicketStatus::New);
});
