<?php

declare(strict_types=1);

use App\Livewire\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

it('renders the login screen for guests (FR-6.1)', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSeeLivewire(Login::class);
});

it('authenticates with valid credentials and redirects to the workspace (FR-6.1)', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'secret-password')
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

it('rejects invalid credentials (FR-6.1)', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'wrong-password')
        ->call('authenticate')
        ->assertHasErrors('email');

    $this->assertGuest();
});

it('throttles after five failed attempts (NFR-3)', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);

    foreach (range(1, 5) as $attempt) {
        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'wrong-password')
            ->call('authenticate')
            ->assertHasErrors('email');
    }

    // Even the correct password is now blocked.
    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'secret-password')
        ->call('authenticate')
        ->assertHasErrors('email');

    $this->assertGuest();
});

it('redirects unauthenticated visitors from the workspace to login (FR-6.1)', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('lets an authenticated user reach the workspace and sign out (FR-6.1)', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/dashboard')->assertOk();

    $this->actingAs($user)->post('/logout')->assertRedirect('/login');
    $this->assertGuest();
});
