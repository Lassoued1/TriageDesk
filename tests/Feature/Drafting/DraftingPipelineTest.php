<?php

declare(strict_types=1);

use App\Ai\ClaudeGateway;
use App\Ai\CostCalculator;
use App\Ai\FakeClaudeGateway;
use App\Ai\LoggingClaudeGateway;
use App\Enums\MessageKind;
use App\Mail\CustomerReply;
use App\Models\AiCall;
use App\Models\Article;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

/*
|--------------------------------------------------------------------------
| Sprint 3 demo script, end to end (§8)
|--------------------------------------------------------------------------
|
| Every stage has its own test; this one walks the seam between them, which is
| where a pipeline usually breaks. It is the demo script executed as code:
| French ticket → draft streamed from English articles → agent edits → send →
| mail out, thread appended, acceptance data stored.
|
*/

uses(RefreshDatabase::class);

it('runs the whole drafting pipeline from French ticket to sent reply (§8)', function () {
    Mail::fake();

    // Two English articles the French ticket can actually reach: retrieval
    // bridges languages only on shared terms, so the demo leans on the product
    // vocabulary a French customer writes anyway (see 3.5).
    $sepa = Article::factory()->create([
        'title' => 'SEPA direct debit rejected',
        'slug' => 'sepa-direct-debit-rejected',
        'body_md' => 'A SEPA mandate is rejected when the bank refuses the debit. Ask the customer to check the IBAN.',
    ]);
    $pdf = Article::factory()->create([
        'title' => 'Download a PDF invoice',
        'slug' => 'download-pdf-invoice',
        'body_md' => 'Open the billing page and choose Download to get the PDF invoice.',
    ]);
    Article::factory()->create([
        'title' => 'Shipping delays',
        'body_md' => 'Parcels can be delayed during peak season.',
    ]);
    Article::factory()->draft()->create([
        'title' => 'SEPA internal notes',
        'body_md' => 'Unfinished SEPA PDF notes that must never reach the model.',
    ]);

    $ticket = Ticket::factory()->create([
        'subject' => 'Prélèvement SEPA rejeté',
        'requester_email' => 'anna@example.com',
        'language' => 'fr',
        'first_response_at' => null,
    ]);
    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'body_text' => 'Bonjour, mon prélèvement SEPA a été rejeté et je ne peux pas télécharger ma facture PDF.',
    ]);

    $draftText = 'Bonjour, votre prélèvement SEPA a été rejeté par la banque. Vérifiez votre IBAN, '
        .'puis téléchargez votre facture PDF depuis la page de facturation.';

    $fake = (new FakeClaudeGateway)->willStream([
        'Bonjour, ',
        'votre prélèvement SEPA',
        ' a été rejeté par la banque. ',
        'Vérifiez votre IBAN, puis téléchargez votre facture PDF depuis la page de facturation.',
    ]);
    app()->instance(ClaudeGateway::class, new LoggingClaudeGateway($fake, app(CostCalculator::class)));

    $agent = User::factory()->create();

    // ---- draft -----------------------------------------------------------
    $this->actingAs($agent)
        ->post(route('tickets.drafts.stream', $ticket))
        ->assertOk()
        ->streamedContent();

    $prompt = $fake->streamRequests[0];
    expect($prompt->userContent)->toContain('Ticket language (ISO 639-1): fr')
        ->toContain('SEPA direct debit rejected')
        ->toContain('Download a PDF invoice')
        // Neither the unrelated article nor the unpublished one reached the model.
        ->not->toContain('Shipping delays')
        ->not->toContain('must never reach the model');

    $draft = ReplyDraft::sole();
    expect($draft->draft_text)->toBe($draftText)
        ->and($draft->grounded)->toBeTrue()
        ->and($draft->citations()->pluck('article_id')->all())->toEqualCanonicalizing([$sepa->id, $pdf->id])
        // Drafting alone has not sent anything (invariant #1).
        ->and($draft->sent_by)->toBeNull();

    Mail::assertNothingQueued();

    // ---- the agent edits one sentence, then sends -------------------------
    $sent = str_replace(
        'Vérifiez votre IBAN',
        'Merci de vérifier votre IBAN auprès de votre banque',
        $draftText,
    );

    $this->actingAs($agent)
        ->post(route('tickets.reply', $ticket), ['body' => $sent, 'draft_id' => $draft->id])
        ->assertRedirect();

    // ---- what the demo has to show ---------------------------------------
    Mail::assertQueued(CustomerReply::class, fn (CustomerReply $mail): bool => $mail->hasTo('anna@example.com'));

    $reply = $ticket->messages()->where('kind', MessageKind::AgentReply)->sole();
    expect($reply->body_text)->toBe($sent)
        ->and($reply->author_id)->toBe($agent->id);

    $draft->refresh();
    expect($draft->sent_by)->toBe($agent->id)
        ->and($draft->sent_message_id)->toBe($reply->id)
        // Edited, so it must not count towards the acceptance rate (FR-4.7).
        ->and((float) $draft->similarity)->toBeLessThan(0.95)
        ->and((float) $draft->similarity)->toBeGreaterThan(0.5);

    expect($ticket->refresh()->first_response_at)->not->toBeNull()
        ->and(AiCall::sole()->cost_eur)->toBeGreaterThan(0);
});
