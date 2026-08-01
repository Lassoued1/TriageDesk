<?php

declare(strict_types=1);

use App\Enums\TicketPriority;
use App\Enums\UserRole;
use App\Livewire\Workspace\TicketList;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Ticket list — filters combine (TC-WSP-02, FR-3.1)
|--------------------------------------------------------------------------
*/

uses(RefreshDatabase::class);

it('combines category, priority and language filters with AND (TC-WSP-02, FR-3.1)', function () {
    $billing = Category::factory()->create(['name' => 'Billing']);
    $technical = Category::factory()->create(['name' => 'Technical']);

    Ticket::factory()->create(['subject' => 'KEEP billing p1 en', 'category_id' => $billing->id, 'priority' => TicketPriority::P1, 'language' => 'en']);
    Ticket::factory()->create(['subject' => 'DROP technical p1 en', 'category_id' => $technical->id, 'priority' => TicketPriority::P1, 'language' => 'en']);
    Ticket::factory()->create(['subject' => 'DROP billing p4 en', 'category_id' => $billing->id, 'priority' => TicketPriority::P4, 'language' => 'en']);
    Ticket::factory()->create(['subject' => 'DROP billing p1 fr', 'category_id' => $billing->id, 'priority' => TicketPriority::P1, 'language' => 'fr']);

    $this->actingAs(User::factory()->create(['role' => UserRole::Agent]));

    Livewire::test(TicketList::class)
        ->set('category', $billing->id)
        ->set('priority', TicketPriority::P1->value)
        ->set('language', 'en')
        ->assertSee('KEEP billing p1 en')
        ->assertDontSee('DROP technical p1 en')
        ->assertDontSee('DROP billing p4 en')
        ->assertDontSee('DROP billing p1 fr');
});

it('filters by assignee (TC-WSP-02, FR-3.1)', function () {
    $lea = User::factory()->create(['name' => 'Lea Agent', 'role' => UserRole::Agent]);
    $marco = User::factory()->create(['name' => 'Marco Agent', 'role' => UserRole::Agent]);

    Ticket::factory()->create(['subject' => 'KEEP assigned to lea', 'assignee_id' => $lea->id]);
    Ticket::factory()->create(['subject' => 'DROP assigned to marco', 'assignee_id' => $marco->id]);

    $this->actingAs($lea);

    Livewire::test(TicketList::class)
        ->set('assignee', $lea->id)
        ->assertSee('KEEP assigned to lea')
        ->assertDontSee('DROP assigned to marco');
});

it('resets all filters (FR-3.1)', function () {
    $billing = Category::factory()->create(['name' => 'Billing']);
    Ticket::factory()->create(['subject' => 'KEEP me visible', 'category_id' => null]);
    Ticket::factory()->create(['subject' => 'billing ticket', 'category_id' => $billing->id]);

    $this->actingAs(User::factory()->create(['role' => UserRole::Agent]));

    Livewire::test(TicketList::class)
        ->set('category', $billing->id)
        ->assertDontSee('KEEP me visible')
        ->call('resetFilters')
        ->assertSee('KEEP me visible');
});
