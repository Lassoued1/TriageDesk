<?php

declare(strict_types=1);

use App\Enums\Locale;
use App\Livewire\Workspace\TicketDetail;
use App\Models\CannedResponse;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| TC-WSP-05 — canned responses in the reply editor (FR-3.4)
|--------------------------------------------------------------------------
|
| Snippets are offered in the ticket's language and inserted into the draft.
| Insertion itself is client-side (appending to the editor without a round
| trip), so what is asserted here is the set the editor is handed.
|
*/

uses(RefreshDatabase::class);

/**
 * @return list<array{title: string, body: string}>
 */
function offeredCanned(Ticket $ticket): array
{
    $view = Livewire::actingAs(User::factory()->create())
        ->test(TicketDetail::class, ['ticket' => $ticket])
        ->viewData('cannedResponses');

    return is_array($view) ? $view : [];
}

it('offers the snippets written in the ticket’s language (TC-WSP-05, FR-3.4)', function () {
    CannedResponse::factory()->create([
        'title' => 'Demande de facture',
        'body' => 'Bonjour, voici votre facture.',
        'locale' => Locale::French,
    ]);
    CannedResponse::factory()->create([
        'title' => 'Invoice request',
        'body' => 'Hello, here is your invoice.',
        'locale' => Locale::English,
    ]);

    $offered = offeredCanned(Ticket::factory()->create(['language' => 'fr']));

    expect($offered)->toHaveCount(1)
        ->and($offered[0]['title'])->toBe('Demande de facture')
        ->and($offered[0]['body'])->toBe('Bonjour, voici votre facture.');
});

it('falls back to every snippet when none match the ticket’s language (FR-3.4)', function () {
    CannedResponse::factory()->create(['title' => 'Invoice request', 'locale' => Locale::English]);
    CannedResponse::factory()->create(['title' => 'Demande de facture', 'locale' => Locale::French]);

    // A German ticket: an empty picker would be worse than an English snippet
    // the agent can adapt.
    expect(offeredCanned(Ticket::factory()->create(['language' => 'de'])))->toHaveCount(2);
});

it('offers everything before triage has set a language (FR-3.4)', function () {
    CannedResponse::factory()->count(3)->create();

    expect(offeredCanned(Ticket::factory()->create(['language' => null])))->toHaveCount(3);
});

it('offers nothing when the library is empty (FR-3.4)', function () {
    expect(offeredCanned(Ticket::factory()->create(['language' => 'en'])))->toBe([]);
});

it('hands the snippets to the reply editor (TC-WSP-05)', function () {
    CannedResponse::factory()->create([
        'title' => 'Refund confirmation',
        'body' => 'Your refund is on its way.',
        'locale' => Locale::English,
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('tickets.show', Ticket::factory()->create(['language' => 'en'])))
        ->assertOk()
        ->assertSee(__('workspace.draft.canned'))
        ->assertSee('Refund confirmation')
        ->assertSee('Your refund is on its way.');
});

it('keeps snippets away from guests, who cannot reply anyway (§6.7)', function () {
    CannedResponse::factory()->create(['title' => 'Refund confirmation', 'locale' => Locale::English]);

    $this->actingAs(User::factory()->guest()->create())
        ->get(route('tickets.show', Ticket::factory()->create(['language' => 'en'])))
        ->assertOk()
        ->assertDontSee(__('workspace.draft.canned'));
});
