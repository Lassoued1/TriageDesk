<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Models\ActivityLog;
use App\Models\AiCall;
use App\Models\Attachment;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\TriageResult;
use App\Models\User;
use App\Support\Gdpr\Anonymizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| TC-GDPR-02 — erasure on request (NFR-4)
|--------------------------------------------------------------------------
|
| Two things have to be true at once: nothing left points at the person, and
| every number on the dashboards still does.
|
*/

uses(RefreshDatabase::class);

function eraseFixture(): Ticket
{
    $ticket = Ticket::factory()->create([
        'requester_name' => 'Camille Roux',
        'requester_email' => 'camille@example.test',
        'subject' => 'Camille Roux — prélèvement rejeté',
        'summary' => 'Camille Roux disputes a SEPA debit.',
        'first_response_at' => now()->subHour(),
    ]);

    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'from_email' => 'camille@example.test',
        'body_text' => 'My IBAN is FR76 3000 and my phone is 06 12 34 56 78.',
    ]);

    return $ticket;
}

it('removes every trace of the person and keeps the statistics (TC-GDPR-02, NFR-4)', function () {
    $ticket = eraseFixture();
    $openedAt = $ticket->created_at;

    app(Anonymizer::class)->erase('camille@example.test');

    $ticket->refresh();
    $message = $ticket->messages()->sole();

    expect($ticket->requester_name)->toBe(Anonymizer::REDACTED)
        ->and($ticket->requester_email)->not->toBe('camille@example.test')
        ->and($ticket->subject)->toBe(Anonymizer::REDACTED)
        ->and($ticket->summary)->toBeNull()
        ->and($message->body_text)->toBe(Anonymizer::REDACTED)
        ->and($message->from_email)->not->toContain('camille')
        // The row survives with its dates, so volume and first-response time
        // are unchanged (FR-5.1).
        ->and($ticket->created_at?->equalTo($openedAt))->toBeTrue()
        ->and($ticket->first_response_at)->not->toBeNull();
});

it('replaces the address with something unmailable and not derived from it (NFR-4)', function () {
    eraseFixture();

    $pseudonym = app(Anonymizer::class)->erase('camille@example.test')['pseudonym'];

    // A hash of an email is pseudonymisation, not anonymisation — the space of
    // real addresses is small enough to walk. And .invalid (RFC 2606) can never
    // receive mail by accident.
    expect($pseudonym)->toEndWith('@example.invalid')
        ->and($pseudonym)->not->toContain('camille')
        ->and($pseudonym)->not->toContain(hash('sha256', 'camille@example.test'));
});

it('gives two erasures two different pseudonyms (NFR-4)', function () {
    Ticket::factory()->create(['requester_email' => 'a@example.test']);
    Ticket::factory()->create(['requester_email' => 'b@example.test']);

    $first = app(Anonymizer::class)->erase('a@example.test')['pseudonym'];
    $second = app(Anonymizer::class)->erase('b@example.test')['pseudonym'];

    expect($first)->not->toBe($second);
});

it('deletes the files the person uploaded (NFR-4)', function () {
    Storage::fake();

    $ticket = eraseFixture();
    $path = UploadedFile::fake()->create('bank-statement.pdf')->store('attachments');
    Attachment::factory()->for($ticket->messages()->sole())->create([
        'path' => $path,
        'filename' => 'camille-roux-statement.pdf',
    ]);

    app(Anonymizer::class)->erase('camille@example.test');

    // The row goes with the file: a filename alone can identify someone.
    expect(Storage::exists($path))->toBeFalse()
        ->and(Attachment::query()->count())->toBe(0);
});

it('keeps the AI ledger and the triage scores intact (FR-5.2 / FR-5.3)', function () {
    $ticket = eraseFixture();
    $call = AiCall::factory()->create(['cost_eur' => 0.02]);
    TriageResult::factory()->for($ticket)->create([
        'ai_call_id' => $call->id,
        'min_confidence' => 0.88,
        'summary' => 'Camille Roux disputes a SEPA debit.',
    ]);

    app(Anonymizer::class)->erase('camille@example.test');

    $triage = TriageResult::query()->sole();

    expect(AiCall::query()->count())->toBe(1)
        ->and((float) $triage->min_confidence)->toBe(0.88)
        // The score is a statistic; the model's summary of a person is not.
        ->and($triage->summary)->toBeNull();
});

it('erases the draft text but not the approver (invariant #1, FR-5.2)', function () {
    $ticket = eraseFixture();
    $agent = User::factory()->create();
    ReplyDraft::factory()->for($ticket)->create([
        'draft_text' => 'Bonjour Camille, votre IBAN…',
        'sent_text' => 'Bonjour Camille, votre IBAN…',
        'sent_by' => $agent->id,
        'similarity' => 0.97,
    ]);

    app(Anonymizer::class)->erase('camille@example.test');

    $draft = ReplyDraft::query()->sole();

    expect($draft->draft_text)->toBe(Anonymizer::REDACTED)
        ->and($draft->sent_text)->toBe(Anonymizer::REDACTED)
        // Who approved the send, and how much they edited, are the record —
        // erasing them would break the HITL audit trail and the acceptance rate.
        ->and($draft->sent_by)->toBe($agent->id)
        ->and($draft->similarity)->toBe(0.97);
});

it('leaves an audit entry naming no one (NFR-4)', function () {
    $ticket = eraseFixture();

    app(Anonymizer::class)->erase('camille@example.test');

    $entry = ActivityLog::where('ticket_id', $ticket->id)->where('event', 'requester_erased')->sole();

    // An erasure that leaves no trace cannot be demonstrated to a regulator.
    expect($entry->payload)->toBe(['reason' => 'gdpr_erasure_request'])
        ->and(json_encode($entry->payload))->not->toContain('camille');
});

it('is safe to run twice (NFR-4)', function () {
    eraseFixture();

    app(Anonymizer::class)->erase('camille@example.test');
    $second = app(Anonymizer::class)->erase('camille@example.test');

    expect($second['tickets'])->toBe(0);
});

// ---------------------------------------------------------------- command

it('refuses to erase a staff account through this door (NFR-4)', function () {
    User::factory()->create(['email' => 'agent@triagedesk.test']);

    // A user has a login, sessions and an authorship trail: half-erasing them
    // here would look like it worked.
    expect(Artisan::call('gdpr:anonymize', ['email' => 'agent@triagedesk.test', '--force' => true]))->toBe(1);
});

it('rejects something that is not an address (NFR-4)', function () {
    expect(Artisan::call('gdpr:anonymize', ['email' => 'not-an-address', '--force' => true]))->toBe(1);
});

it('reports honestly when the address opened no ticket (NFR-4)', function () {
    expect(Artisan::call('gdpr:anonymize', ['email' => 'nobody@example.test', '--force' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('nothing to erase');
});
