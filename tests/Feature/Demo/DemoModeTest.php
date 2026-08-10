<?php

declare(strict_types=1);

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;

/*
|--------------------------------------------------------------------------
| TC-ADM-03 — demo mode (FR-6.4)
|--------------------------------------------------------------------------
|
| Two claims: a guest can look at everything and change nothing, and the demo
| puts itself back the way it was. Both are what make a public URL with a
| published password defensible.
|
*/

uses(RefreshDatabase::class);

// ------------------------------------------------------------------ landing

it('shows the demo landing to a signed-out visitor (S10, FR-6.4)', function () {
    Config::set('triagedesk.demo_mode', true);

    $this->get('/')
        ->assertOk()
        ->assertSee(__('demo.explore'))
        // The read-only nature is stated next to the button, not discovered
        // after clicking something that then refuses.
        ->assertSee(__('demo.read_only'));
});

it('keeps the dashboard redirect when demo mode is off (FR-6.4)', function () {
    Config::set('triagedesk.demo_mode', false);

    $this->get('/')->assertRedirect(route('dashboard'));
});

it('sends a signed-in visitor past the landing (S10)', function () {
    Config::set('triagedesk.demo_mode', true);

    $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('dashboard'));
});

// -------------------------------------------------------------- guest login

it('signs a visitor in as the read-only guest (FR-6.4)', function () {
    Config::set('triagedesk.demo_mode', true);
    $guest = User::factory()->guest()->create();

    $this->post(route('demo.login'))->assertRedirect(route('dashboard'));

    expect(auth()->id())->toBe($guest->id);
});

it('refuses the one-click login when demo mode is off (FR-6.4)', function () {
    Config::set('triagedesk.demo_mode', false);
    User::factory()->guest()->create();

    $this->post(route('demo.login'))->assertNotFound();

    expect(auth()->check())->toBeFalse();
});

it('never signs anyone in as an agent or admin (§6.7)', function () {
    Config::set('triagedesk.demo_mode', true);
    User::factory()->create(['role' => UserRole::Admin, 'email' => 'aaa@triagedesk.test']);

    // No guest account exists: the route must fail rather than fall back to
    // whichever user it happens to find first.
    $this->post(route('demo.login'))->assertNotFound();

    expect(auth()->check())->toBeFalse();
});

// --------------------------------------------------------------- read-only

it('lets a guest read the workspace and change nothing (TC-ADM-03, §6.7)', function () {
    $guest = User::factory()->guest()->create();
    $ticket = Ticket::factory()->create(['status' => TicketStatus::New]);

    $this->actingAs($guest)->get(route('tickets.show', $ticket))->assertOk();
    $this->actingAs($guest)->get(route('dashboard'))->assertOk();

    // Every writing route, refused.
    $this->actingAs($guest)->post(route('tickets.triage', $ticket))->assertForbidden();
    $this->actingAs($guest)->post(route('tickets.drafts.stream', $ticket))->assertForbidden();
    $this->actingAs($guest)->post(route('tickets.reply', $ticket), ['body' => 'nope'])->assertForbidden();
    $this->actingAs($guest)->get(route('articles.index'))->assertForbidden();
    $this->actingAs($guest)->get(route('settings'))->assertForbidden();

    expect($ticket->refresh()->status)->toBe(TicketStatus::New);
});

// ------------------------------------------------------------------- reset

it('refuses to wipe anything when demo mode is off (FR-6.4)', function () {
    Config::set('triagedesk.demo_mode', false);
    Ticket::factory()->count(3)->create();

    expect(Artisan::call('demo:reset'))->toBe(1)
        // The guard is the flag, not the environment: a deployment with real
        // conversations is exactly the one that would have passed an
        // "is this production?" check.
        ->and(Ticket::query()->count())->toBe(3);
});

it('restores the seeded state (TC-ADM-03, FR-6.4)', function () {
    Config::set('triagedesk.demo_mode', true);

    Artisan::call('demo:reset');
    $seeded = Ticket::query()->count();

    // Rummage around the way a visitor would.
    Ticket::query()->limit(20)->get()->each->delete();
    Ticket::factory()->count(5)->create(['subject' => 'Left behind by a visitor']);

    Artisan::call('demo:reset');

    expect(Ticket::query()->count())->toBe($seeded)
        ->and(Ticket::where('subject', 'Left behind by a visitor')->exists())->toBeFalse()
        ->and(User::where('email', 'guest@triagedesk.test')->count())->toBe(1);
})->group('slow');
