<?php

declare(strict_types=1);

use App\Ai\ClaudeGateway;
use App\Ai\CostCalculator;
use App\Ai\FakeClaudeGateway;
use App\Ai\LoggingClaudeGateway;
use App\Enums\MessageKind;
use App\Models\Article;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| TC-DRA-04 — the draft follows the ticket's language (FR-4.4)
|--------------------------------------------------------------------------
|
| A French ticket answered from an English corpus must produce a French reply.
| The model's own output cannot be asserted against a fake, so the assertion is
| on the prompt the fake captured — that is the contract we control — plus the
| draft that gets persisted from it.
|
*/

uses(RefreshDatabase::class);

/**
 * @param  list<string>  $deltas
 */
function drafting(array $deltas): FakeClaudeGateway
{
    $fake = (new FakeClaudeGateway)->willStream($deltas);

    app()->instance(ClaudeGateway::class, new LoggingClaudeGateway($fake, app(CostCalculator::class)));

    return $fake;
}

function frenchTicket(string $body = 'Bonjour, le bouton pour obtenir ma facture en PDF ne fonctionne pas.'): Ticket
{
    $ticket = Ticket::factory()->create([
        'subject' => 'Impossible de télécharger ma facture',
        'language' => 'fr',
    ]);

    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'body_text' => $body,
    ]);

    return $ticket;
}

it('drafts in French from English articles (TC-DRA-04, FR-4.4)', function () {
    // The demo-script case (§8). Cross-language retrieval works on the terms
    // both languages share — here the format name; "facture" and "invoice"
    // share nothing, which is what the next test pins down.
    Article::factory()->create([
        'title' => 'PDF invoice download',
        'body_md' => 'Open the billing page and click download to get a PDF invoice.',
    ]);

    $fake = drafting(['Bonjour,', ' votre facture est disponible', ' dans la page de facturation.']);

    $this->actingAs(User::factory()->create())
        ->post(route('tickets.drafts.stream', frenchTicket()))
        ->streamedContent();

    $prompt = $fake->streamRequests[0];

    // The prompt states the target language and the cross-language rule…
    expect($prompt->userContent)->toContain('Ticket language (ISO 639-1): fr')
        ->and($prompt->system)->toContain('English articles must still produce a French reply')
        // …while the articles it was given really are the English ones.
        ->and($prompt->userContent)->toContain('PDF invoice download')
        ->and($prompt->userContent)->toContain('billing page');

    $draft = ReplyDraft::sole();
    expect($draft->draft_text)->toBe('Bonjour, votre facture est disponible dans la page de facturation.')
        ->and($draft->grounded)->toBeTrue();
});

it('still drafts in French when no English article matches (FR-4.4 / FR-4.6)', function () {
    // The documented limit of full-text retrieval: "facture" and "invoice"
    // share no lexeme, so a French ticket phrased entirely in French retrieves
    // nothing from an English corpus. The language rule is unaffected — the
    // reply is still French, just ungrounded. Closing this gap is the pgvector
    // upgrade (§12), not a prompt change.
    Article::factory()->create([
        'title' => 'Invoice download',
        'body_md' => 'Open the billing page and click download.',
    ]);

    $fake = drafting(['Bonjour, je vérifie cela.']);

    $this->actingAs(User::factory()->create())
        ->post(route('tickets.drafts.stream', frenchTicket('Le téléchargement de ma facture échoue.')))
        ->streamedContent();

    expect($fake->streamRequests[0]->userContent)
        ->toContain('(none matched this ticket)')
        ->toContain('Ticket language (ISO 639-1): fr')
        ->and(ReplyDraft::sole()->grounded)->toBeFalse();
});

it('shows the agent which language the draft will be written in (FR-4.4)', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('tickets.show', frenchTicket()))
        ->assertOk()
        ->assertSee(__('workspace.draft.language', ['language' => __('workspace.language.fr')]));
});

it('falls back to the customer’s own language when triage has not run (FR-4.4)', function () {
    $ticket = Ticket::factory()->create(['subject' => 'Hola', 'language' => null]);
    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'body_text' => 'Hola, no puedo descargar mi factura.',
    ]);

    $fake = drafting(['Hola,']);

    $this->actingAs(User::factory()->create())
        ->post(route('tickets.drafts.stream', $ticket))
        ->streamedContent();

    expect($fake->streamRequests[0]->userContent)
        ->toContain('reply in the language the customer wrote in');

    // The panel says so too, rather than naming a language it does not know.
    $this->actingAs(User::factory()->create())
        ->get(route('tickets.show', $ticket))
        ->assertSee(__('workspace.draft.language_unknown'));
});

it('names a language outside the UI locales by its code (FR-4.4)', function () {
    // Triage returns any ISO 639-1 code, not just the two the UI ships in;
    // the panel must not render a missing translation key.
    $ticket = Ticket::factory()->create(['language' => 'de']);
    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'body_text' => 'Guten Tag, meine Rechnung fehlt.',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('tickets.show', $ticket))
        ->assertOk()
        ->assertSee(__('workspace.draft.language', ['language' => 'DE']))
        ->assertDontSee('workspace.language.de');
});
