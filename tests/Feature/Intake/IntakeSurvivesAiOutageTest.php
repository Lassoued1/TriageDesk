<?php

declare(strict_types=1);

use App\Ai\ClaudeGateway;
use App\Ai\CostCalculator;
use App\Ai\Exceptions\TransientServerException;
use App\Ai\FakeClaudeGateway;
use App\Ai\LoggingClaudeGateway;
use App\Enums\TicketStatus;
use App\Enums\TriageOutcome;
use App\Jobs\TriageTicket;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TriageResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/*
|--------------------------------------------------------------------------
| TC-INT-07 — an AI outage never blocks intake (FR-1.5 / NFR-2, invariant #2)
|--------------------------------------------------------------------------
|
| The gateway throws on every call. Intake must still answer 2xx and persist a
| complete, untriaged ticket that lands in the manual queue.
|
*/

uses(RefreshDatabase::class);

const OUTAGE_SECRET = 'outage-secret';

beforeEach(function () {
    config()->set('services.inbound_mail.driver', 'postmark');
    config()->set('services.inbound_mail.secret', OUTAGE_SECRET);
    Category::factory()->create(['name' => 'Billing', 'slug' => 'billing', 'active' => true]);

    // Every Claude call fails, for the whole test.
    $fake = (new FakeClaudeGateway)->alwaysThrow(new TransientServerException('provider down'));
    app()->instance(ClaudeGateway::class, new LoggingClaudeGateway($fake, app(CostCalculator::class)));
});

function postOutageEmail(): TestResponse
{
    $payload = [
        'FromFull' => ['Email' => 'anna@example.com', 'Name' => 'Anna Muster'],
        'Subject' => 'Double charge on my June invoice',
        'TextBody' => 'I was charged twice.',
        'Headers' => [],
        'Attachments' => [],
    ];
    $body = (string) json_encode($payload);

    return test()->call('POST', '/webhooks/inbound-email', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_WEBHOOK_SIGNATURE' => base64_encode(hash_hmac('sha256', $body, OUTAGE_SECRET, true)),
    ], $body);
}

it('still accepts and persists an email ticket while the AI is down (TC-INT-07, FR-1.5)', function () {
    // Partial fake: intake still runs inline, triage is queued as it is in
    // production (async) rather than executing inside the request.
    Queue::fake([TriageTicket::class]);

    postOutageEmail()->assertOk();

    $ticket = Ticket::sole();
    expect($ticket->status)->toBe(TicketStatus::New)
        ->and($ticket->subject)->toBe('Double charge on my June invoice')
        ->and($ticket->messages()->count())->toBe(1)
        // Untriaged: no labels were guessed (invariant #2).
        ->and($ticket->priority)->toBeNull()
        ->and($ticket->category_id)->toBeNull();

    Queue::assertPushed(TriageTicket::class);
});

it('leaves the ticket in the manual queue once triage gives up (TC-INT-07, NFR-2)', function () {
    Queue::fake([TriageTicket::class]);

    postOutageEmail()->assertOk();

    $ticket = Ticket::sole();

    // The queue exhausted its 3 attempts against the failing gateway.
    (new TriageTicket($ticket->id))->failed(new TransientServerException('provider down'));

    expect($ticket->refresh()->needs_manual_triage)->toBeTrue()
        ->and($ticket->priority)->toBeNull()
        ->and(TriageResult::where('ticket_id', $ticket->id)->sole()->outcome)
        ->toBe(TriageOutcome::Failed);
});
