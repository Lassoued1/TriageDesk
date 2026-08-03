<?php

declare(strict_types=1);

use App\Ai\ClaudeGateway;
use App\Ai\CostCalculator;
use App\Ai\Exceptions\ClientErrorException;
use App\Ai\Exceptions\InvalidStructuredOutputException;
use App\Ai\Exceptions\RefusalException;
use App\Ai\Exceptions\TransientServerException;
use App\Ai\FakeClaudeGateway;
use App\Ai\LoggingClaudeGateway;
use App\Enums\AiCallStatus;
use App\Enums\Sentiment;
use App\Enums\TicketPriority;
use App\Enums\TriageOutcome;
use App\Jobs\TriageTicket;
use App\Models\AiCall;
use App\Models\Category;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TriageResult;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| TriageTicket — the triage pipeline (FR-2.1 / 2.2 / 2.3 / 2.4)
|--------------------------------------------------------------------------
|
| The job runs against FakeClaudeGateway wrapped in the real logging decorator,
| so ai_calls rows are produced exactly as in production (TEST_PLAN §3.3).
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    Category::factory()->create(['name' => 'Billing', 'slug' => 'billing', 'active' => true]);
    Category::factory()->create(['name' => 'Technical', 'slug' => 'technical', 'active' => true]);
    config()->set('ai.confidence_threshold', 0.70);
});

/** @return array<string, mixed> */
function triagePayload(float $confidence = 0.95, string $category = 'billing'): array
{
    return [
        'category' => ['value' => $category, 'confidence' => $confidence],
        'priority' => ['value' => 'P2', 'confidence' => $confidence],
        'sentiment' => ['value' => 'negative', 'confidence' => $confidence],
        'language' => ['value' => 'fr', 'confidence' => $confidence],
        'summary' => 'Le client a été prélevé deux fois.',
    ];
}

function ticketToTriage(): Ticket
{
    $ticket = Ticket::factory()->create(['subject' => 'Double charge']);
    Message::factory()->for($ticket)->create(['body_text' => 'On m’a prélevé deux fois.']);

    return $ticket;
}

/** Bind the fake behind the real logging decorator and run the job. */
function runTriage(FakeClaudeGateway $fake, Ticket $ticket): void
{
    app()->instance(ClaudeGateway::class, new LoggingClaudeGateway($fake, app(CostCalculator::class)));

    app()->call([new TriageTicket($ticket->id), 'handle']);
}

it('applies all five triage fields from the structured output (TC-TRI-01, FR-2.1)', function () {
    $ticket = ticketToTriage();

    runTriage((new FakeClaudeGateway)->willReturn(triagePayload()), $ticket);

    $ticket->refresh();
    expect($ticket->priority)->toBe(TicketPriority::P2)
        ->and($ticket->sentiment)->toBe(Sentiment::Negative)
        ->and($ticket->language)->toBe('fr')
        ->and($ticket->summary)->toBe('Le client a été prélevé deux fois.')
        ->and($ticket->category?->slug)->toBe('billing')
        ->and($ticket->needs_manual_triage)->toBeFalse();

    $result = TriageResult::sole();
    expect($result->outcome)->toBe(TriageOutcome::Applied)
        ->and((float) $result->min_confidence)->toBe(0.95);
});

it('logs the call with model, tokens, cost and latency (TC-TRI-05, FR-2.4)', function () {
    $ticket = ticketToTriage();

    runTriage((new FakeClaudeGateway)->willReturn(triagePayload()), $ticket);

    $call = AiCall::sole();
    expect($call->status)->toBe(AiCallStatus::Ok)
        ->and($call->model)->toBe(config('ai.models.triage'))
        ->and($call->input_tokens)->toBeGreaterThan(0)
        ->and((float) $call->cost_eur)->toBeGreaterThan(0.0);

    // The triage row links back to the call that produced it (§6.4).
    expect(TriageResult::sole()->ai_call_id)->toBe($call->id);
});

it('retries invalid output exactly once, then applies the labels (TC-TRI-02, FR-2.2)', function () {
    $ticket = ticketToTriage();

    $fake = (new FakeClaudeGateway)
        ->willThrow(new InvalidStructuredOutputException)
        ->willReturn(triagePayload());

    runTriage($fake, $ticket);

    expect($fake->callCount())->toBe(2)
        ->and(AiCall::count())->toBe(2)
        ->and($ticket->refresh()->priority)->toBe(TicketPriority::P2)
        ->and(TriageResult::sole()->outcome)->toBe(TriageOutcome::Applied);
});

it('routes to the manual queue after two invalid outputs, with no partial labels (TC-TRI-03, FR-2.2)', function () {
    $ticket = ticketToTriage();

    $fake = (new FakeClaudeGateway)->alwaysThrow(new InvalidStructuredOutputException);

    runTriage($fake, $ticket);

    $ticket->refresh();
    expect($fake->callCount())->toBe(2)
        ->and($ticket->needs_manual_triage)->toBeTrue()
        ->and($ticket->priority)->toBeNull()
        ->and($ticket->category_id)->toBeNull()
        ->and($ticket->sentiment)->toBeNull()
        ->and($ticket->summary)->toBeNull();

    expect(TriageResult::sole()->outcome)->toBe(TriageOutcome::InvalidOutput);
});

it('withholds labels when the minimum confidence is below the threshold (TC-TRI-04, FR-2.3)', function () {
    $ticket = ticketToTriage();

    $payload = triagePayload();
    $payload['priority']['confidence'] = 0.40;

    runTriage((new FakeClaudeGateway)->willReturn($payload), $ticket);

    $ticket->refresh();
    expect($ticket->needs_manual_triage)->toBeTrue()
        ->and($ticket->priority)->toBeNull()
        ->and($ticket->category_id)->toBeNull();

    // Confidences are still recorded so the queue can highlight the weak field.
    $result = TriageResult::sole();
    expect($result->outcome)->toBe(TriageOutcome::LowConfidence)
        ->and((float) $result->min_confidence)->toBe(0.40)
        ->and((float) $result->priority_confidence)->toBe(0.40);
});

it('treats a category outside the allowed set as invalid output (FR-2.2)', function () {
    $ticket = ticketToTriage();

    $fake = (new FakeClaudeGateway)->alwaysReturn(triagePayload(category: 'not-a-category'));

    runTriage($fake, $ticket);

    expect($ticket->refresh()->needs_manual_triage)->toBeTrue()
        ->and(TriageResult::sole()->outcome)->toBe(TriageOutcome::InvalidOutput);
});

it('sends a refusal straight to the manual queue without retrying (§4.1)', function () {
    $ticket = ticketToTriage();

    $fake = (new FakeClaudeGateway)->alwaysThrow(new RefusalException);

    runTriage($fake, $ticket);

    expect($fake->callCount())->toBe(1)
        ->and($ticket->refresh()->needs_manual_triage)->toBeTrue()
        ->and(TriageResult::sole()->outcome)->toBe(TriageOutcome::Failed)
        ->and(AiCall::sole()->status)->toBe(AiCallStatus::Refusal);
});

it('sends a 4xx straight to the manual queue without retrying (§4.1)', function () {
    $ticket = ticketToTriage();

    $fake = (new FakeClaudeGateway)->alwaysThrow(new ClientErrorException);

    runTriage($fake, $ticket);

    expect($fake->callCount())->toBe(1)
        ->and($ticket->refresh()->needs_manual_triage)->toBeTrue()
        ->and(TriageResult::sole()->outcome)->toBe(TriageOutcome::Failed);
});

it('rethrows a retryable failure so the queue backs off (NFR-2)', function () {
    $ticket = ticketToTriage();

    $fake = (new FakeClaudeGateway)->alwaysThrow(new TransientServerException('provider down'));
    app()->instance(ClaudeGateway::class, new LoggingClaudeGateway($fake, app(CostCalculator::class)));

    expect(fn () => app()->call([new TriageTicket($ticket->id), 'handle']))
        ->toThrow(TransientServerException::class);

    // Nothing applied yet — the queue will retry before failed() gives up.
    expect($ticket->refresh()->priority)->toBeNull()
        ->and(TriageResult::count())->toBe(0);
});

it('flags the ticket for a human once the queue exhausts its retries (TC-INT-07, FR-1.5)', function () {
    $ticket = ticketToTriage();

    (new TriageTicket($ticket->id))->failed(new TransientServerException('provider down'));

    expect($ticket->refresh()->needs_manual_triage)->toBeTrue()
        ->and(TriageResult::sole()->outcome)->toBe(TriageOutcome::Failed);
});

it('configures three attempts with backoff (NFR-2)', function () {
    $job = new TriageTicket('irrelevant');

    expect($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([10, 30]);
});
