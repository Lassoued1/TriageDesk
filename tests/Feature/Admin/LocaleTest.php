<?php

declare(strict_types=1);

use App\Enums\Locale;
use App\Livewire\Public\TicketForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| The locale actually reaching the screen (FR-6.3)
|--------------------------------------------------------------------------
|
| Key parity (TC-ADM-02) proves the French translations exist. These prove they
| are reachable — which is a separate claim, and the one that was false: the
| users table has carried a `locale` column since S1 and nothing read it.
|
*/

uses(RefreshDatabase::class);

it('renders the app in the signed-in user’s language (FR-6.3)', function () {
    $agent = User::factory()->create(['locale' => Locale::French]);

    $this->actingAs($agent)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Tableaux de bord')
        ->assertDontSee('What the desk did');
});

it('translates the role shown in the header (FR-6.1 / FR-6.3)', function () {
    $guest = User::factory()->guest()->create(['locale' => Locale::French]);

    // Admin and Agent read the same in both languages, which is how this stayed
    // hardcoded English without ever looking wrong.
    $this->actingAs($guest)->get(route('dashboard'))->assertSee('Invité');
});

it('stores an agent’s choice on their record, not just their session (FR-6.3)', function () {
    $agent = User::factory()->create(['locale' => Locale::English]);

    $this->actingAs($agent)
        ->from(route('dashboard'))
        ->post(route('locale.switch', 'fr'))
        ->assertRedirect(route('dashboard'));

    // The preference belongs to the person, so it survives this session.
    expect($agent->refresh()->locale)->toBe(Locale::French);
});

it('prefers the stored preference over the session (FR-6.3)', function () {
    $agent = User::factory()->create(['locale' => Locale::French]);

    $this->actingAs($agent)
        ->withSession(['locale' => 'en'])
        ->get(route('dashboard'))
        ->assertSee('Tableaux de bord');
});

it('remembers a signed-out visitor’s choice in the session (FR-6.3)', function () {
    $this->from(route('login'))->post(route('locale.switch', 'fr'))->assertRedirect(route('login'));

    $this->get(route('login'))->assertSee('Se connecter');
});

it('offers the switch before sign-in, where a French visitor arrives (S1)', function () {
    $this->get(route('login'))
        ->assertSee('Français')
        ->assertSee('English');
});

it('refuses a locale the app does not ship (FR-6.3)', function () {
    $this->post(route('locale.switch', 'de'))->assertNotFound();

    expect(session()->has('locale'))->toBeFalse();
});

it('speaks the visitor’s language when a form is rejected (FR-6.3)', function () {
    App::setLocale('fr');

    // The public form is the one screen a French customer is guaranteed to
    // reach, and validation messages are the strings least likely to be keyed.
    Livewire::test(TicketForm::class)
        ->set('email', 'not-an-address')
        ->call('submit')
        ->assertHasErrors('email');

    expect(__('validation.email', ['attribute' => __('validation.attributes.email')]))
        ->toBe('Le champ adresse e-mail doit être une adresse e-mail valide.');
});

it('falls back to English for a rule it does not translate (FR-6.3)', function () {
    App::setLocale('fr');

    // The French file covers only the rules in use; the framework's English
    // wording still answers for the rest, rather than a raw key leaking out.
    expect(__('validation.url', ['attribute' => 'lien']))->not->toStartWith('validation.');
});
