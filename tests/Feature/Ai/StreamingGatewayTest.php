<?php

declare(strict_types=1);

use App\Ai\CostCalculator;
use App\Ai\Exceptions\RateLimitedException;
use App\Ai\Exceptions\RefusalException;
use App\Ai\FakeClaudeGateway;
use App\Ai\LoggingClaudeGateway;
use App\Ai\StreamRequest;
use App\Ai\Usage;
use App\Enums\AiCallPurpose;
use App\Enums\AiCallStatus;
use App\Models\AiCall;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| Streaming through the gateway seam (§4.4, invariant #3)
|--------------------------------------------------------------------------
|
| Drafts stream, but they stream through the same seam as everything else: the
| deltas reach the caller as they arrive, and one ai_calls row is written when
| the stream ends — including when it ends badly.
|
*/

uses(RefreshDatabase::class);

function streamRequest(): StreamRequest
{
    return new StreamRequest(
        model: 'claude-opus-4-8',
        system: 'You draft support replies.',
        userContent: 'Ticket: invoice question',
        maxTokens: 2000,
    );
}

function logged(FakeClaudeGateway $fake): LoggingClaudeGateway
{
    // The container-bound calculator, so the test prices calls exactly as
    // production does rather than against a hand-rolled price book.
    return new LoggingClaudeGateway($fake, app(CostCalculator::class));
}

it('delivers each fragment as it arrives and returns the full text (§4.4)', function () {
    $fake = (new FakeClaudeGateway)->willStream(['Bonjour', ', ', 'voici votre facture.']);

    $received = [];
    $result = $fake->stream(streamRequest(), function (string $delta) use (&$received): void {
        $received[] = $delta;
    });

    // Fragment-by-fragment, not one blob: this is what the SSE endpoint relays.
    expect($received)->toBe(['Bonjour', ', ', 'voici votre facture.'])
        ->and($result->text)->toBe('Bonjour, voici votre facture.');
});

it('logs one ai_calls row for a streamed draft (FR-2.4)', function () {
    $fake = (new FakeClaudeGateway)->willStream(['Hello'], new Usage(
        model: 'claude-opus-4-8',
        inputTokens: 1200,
        outputTokens: 300,
        cacheReadInputTokens: 1000,
        cacheCreationInputTokens: 0,
        latencyMs: 900,
        stopReason: 'end_turn',
    ));

    $result = logged($fake)->stream(streamRequest(), fn (string $delta) => null);

    $call = AiCall::sole();
    expect($call->purpose)->toBe(AiCallPurpose::Draft)
        ->and($call->status)->toBe(AiCallStatus::Ok)
        ->and($call->input_tokens)->toBe(1200)
        ->and($call->output_tokens)->toBe(300)
        ->and($call->cache_read_tokens)->toBe(1000)
        ->and((float) $call->cost_eur)->toBeGreaterThan(0.0)
        // The caller can trace the draft it just produced back to its cost row.
        ->and($result->aiCallId)->toBe($call->id);
});

it('still logs a call when the stream fails mid-way (FR-2.4)', function () {
    $fake = (new FakeClaudeGateway)->willThrowOnStream(new RateLimitedException('slow down'));

    expect(fn () => logged($fake)->stream(streamRequest(), fn (string $delta) => null))
        ->toThrow(RateLimitedException::class);

    $call = AiCall::sole();
    expect($call->status)->toBe(AiCallStatus::Error)
        ->and($call->error_code)->toBe('rate_limited')
        ->and($call->purpose)->toBe(AiCallPurpose::Draft);
});

it('records a refusal as its own outcome, not an error (§4.1)', function () {
    $fake = (new FakeClaudeGateway)->willThrowOnStream(new RefusalException('declined'));

    expect(fn () => logged($fake)->stream(streamRequest(), fn (string $delta) => null))
        ->toThrow(RefusalException::class);

    expect(AiCall::sole()->status)->toBe(AiCallStatus::Refusal);
});

it('records the streaming request for assertions and refuses unscripted calls', function () {
    $fake = new FakeClaudeGateway;

    expect(fn () => $fake->stream(streamRequest(), fn (string $delta) => null))
        ->toThrow(LogicException::class);

    $fake->willStream(['ok']);
    $fake->stream(streamRequest(), fn (string $delta) => null);

    // Two: the request is recorded before the outcome is resolved, so even the
    // rejected call is visible to assertions — same contract as structured().
    expect($fake->streamRequests)->toHaveCount(2)
        ->and($fake->streamRequests[0]->purpose)->toBe(AiCallPurpose::Draft)
        // Structured and streaming scripts are independent queues.
        ->and($fake->requests)->toBeEmpty();
});
