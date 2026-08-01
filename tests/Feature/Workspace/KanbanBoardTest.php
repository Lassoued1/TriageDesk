<?php

declare(strict_types=1);

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Workspace\KanbanBoard;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Kanban board — status columns + drag transition (TC-WSP-01, FR-3.1)
|--------------------------------------------------------------------------
*/

uses(RefreshDatabase::class);

it('shows the five status columns and places tickets in them (TC-WSP-01, FR-3.1)', function () {
    Ticket::factory()->create(['status' => TicketStatus::New, 'subject' => 'Fresh arrival']);
    Ticket::factory()->create(['status' => TicketStatus::Open, 'subject' => 'Work in progress']);

    $this->actingAs(User::factory()->create(['role' => UserRole::Agent]));

    Livewire::test(KanbanBoard::class)
        ->assertSee(__('workspace.status.new'))
        ->assertSee(__('workspace.status.open'))
        ->assertSee(__('workspace.status.waiting'))
        ->assertSee(__('workspace.status.resolved'))
        ->assertSee(__('workspace.status.closed'))
        ->assertSee('Fresh arrival')
        ->assertSee('Work in progress');
});

it('transitions a ticket status on drop (TC-WSP-01, FR-3.1)', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::New]);

    $this->actingAs(User::factory()->create(['role' => UserRole::Agent]));

    Livewire::test(KanbanBoard::class)
        ->call('moveTicket', $ticket->id, TicketStatus::Open->value);

    expect($ticket->fresh()->status)->toBe(TicketStatus::Open);
});

it('ignores an unknown target status (FR-3.1)', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::New]);

    $this->actingAs(User::factory()->create(['role' => UserRole::Agent]));

    Livewire::test(KanbanBoard::class)
        ->call('moveTicket', $ticket->id, 'not-a-status');

    expect($ticket->fresh()->status)->toBe(TicketStatus::New);
});

it('forbids a guest from moving a ticket (TC-SEC-01, FR-6.1)', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::New]);

    $this->actingAs(User::factory()->guest()->create());

    Livewire::test(KanbanBoard::class)
        ->call('moveTicket', $ticket->id, TicketStatus::Open->value)
        ->assertForbidden();

    expect($ticket->fresh()->status)->toBe(TicketStatus::New);
});
