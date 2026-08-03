<?php

declare(strict_types=1);

use App\Ai\CostCalculator;
use App\Ai\Exceptions\ClientErrorException;
use App\Ai\Exceptions\InvalidStructuredOutputException;
use App\Ai\Exceptions\RefusalException;
use App\Ai\Exceptions\TransientServerException;
use App\Ai\FakeClaudeGateway;
use App\Ai\LoggingClaudeGateway;
use App\Ai\StructuredRequest;
use App\Ai\Usage;
use App\Enums\AiCallPurpose;
use App\Enums\AiCallStatus;
use App\Models\AiCall;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| LoggingClaudeGateway — one ai_calls row per call (FR-2.4)
|--------------------------------------------------------------------------
|
| The decorator wraps a scripted fake, so the same logging runs regardless of
| backend. Sets up TC-TRI-05 (the triage job asserts against this row).
|
*/

uses(RefreshDatabase::class);

function triageRequest(): StructuredRequest
{
    return new StructuredRequest(
        model: 'claude-opus-4-8',
        system: 'You are a triage classifier.',
        userContent: 'My June invoice was charged twice.',
        schema: ['type' => 'object', 'additionalProperties' => false],
        schemaName: 'triage',
        maxTokens: 1000,
        purpose: AiCallPurpose::Triage,
    );
}

function loggingGateway(FakeClaudeGateway $fake): LoggingClaudeGateway
{
    return new LoggingClaudeGateway($fake, app(CostCalculator::class));
}

it('logs a successful call with tokens, cache reads, cost and latency (FR-2.4)', function () {
    $fake = (new FakeClaudeGateway)->willReturn(
        ['category' => ['value' => 'billing', 'confidence' => 0.9]],
        new Usage(
            model: 'claude-opus-4-8',
            inputTokens: 1200,
            outputTokens: 300,
            cacheReadInputTokens: 800,
            cacheCreationInputTokens: 0,
            latencyMs: 0,
            stopReason: 'end_turn',
        ),
    );

    loggingGateway($fake)->structured(triageRequest());

    $call = AiCall::sole();
    $expectedCost = app(CostCalculator::class)->costEur('claude-opus-4-8', 1200, 300, 800, 0);

    expect($call->purpose)->toBe(AiCallPurpose::Triage)
        ->and($call->model)->toBe('claude-opus-4-8')
        ->and($call->input_tokens)->toBe(1200)
        ->and($call->output_tokens)->toBe(300)
        ->and($call->cache_read_tokens)->toBe(800)
        ->and($call->cache_write_tokens)->toBe(0)
        ->and($call->status)->toBe(AiCallStatus::Ok)
        ->and($call->error_code)->toBeNull()
        ->and((float) $call->cost_eur)->toBe($expectedCost)
        ->and($expectedCost)->toBeGreaterThan(0.0);
});

it('logs a refusal outcome and re-throws (FR-2.4)', function () {
    $fake = (new FakeClaudeGateway)->willThrow(new RefusalException);

    expect(fn () => loggingGateway($fake)->structured(triageRequest()))
        ->toThrow(RefusalException::class);

    $call = AiCall::sole();
    expect($call->status)->toBe(AiCallStatus::Refusal)
        ->and($call->input_tokens)->toBe(0)
        ->and((float) $call->cost_eur)->toBe(0.0)
        ->and($call->error_code)->toBeNull();
});

it('logs an invalid-output outcome and re-throws (FR-2.4)', function () {
    $fake = (new FakeClaudeGateway)->willThrow(new InvalidStructuredOutputException);

    expect(fn () => loggingGateway($fake)->structured(triageRequest()))
        ->toThrow(InvalidStructuredOutputException::class);

    expect(AiCall::sole()->status)->toBe(AiCallStatus::InvalidOutput);
});

it('logs a failed call with an error code and re-throws (FR-2.4)', function () {
    $fake = (new FakeClaudeGateway)->willThrow(new TransientServerException('provider down'));

    expect(fn () => loggingGateway($fake)->structured(triageRequest()))
        ->toThrow(TransientServerException::class);

    $call = AiCall::sole();
    expect($call->status)->toBe(AiCallStatus::Error)
        ->and($call->error_code)->toBe('transient_server');
});

it('tags a 4xx failure as a client_error (FR-2.4)', function () {
    $fake = (new FakeClaudeGateway)->willThrow(new ClientErrorException);

    expect(fn () => loggingGateway($fake)->structured(triageRequest()))
        ->toThrow(ClientErrorException::class);

    $call = AiCall::sole();
    expect($call->status)->toBe(AiCallStatus::Error)
        ->and($call->error_code)->toBe('client_error');
});

it('records one row per call (FR-2.4)', function () {
    $fake = (new FakeClaudeGateway)
        ->willThrow(new TransientServerException)
        ->willReturn(['category' => ['value' => 'billing']]);
    $gateway = loggingGateway($fake);

    expect(fn () => $gateway->structured(triageRequest()))->toThrow(TransientServerException::class);
    $gateway->structured(triageRequest());

    // ULIDs sort by creation time, so id order is call order. pluck applies the
    // model cast, so these come back as enum instances.
    expect(AiCall::count())->toBe(2)
        ->and(AiCall::orderBy('id')->pluck('status')->all())
        ->toBe([AiCallStatus::Error, AiCallStatus::Ok]);
});
