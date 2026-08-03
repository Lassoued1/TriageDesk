<?php

declare(strict_types=1);

use App\Ai\Exceptions\ClaudeException;
use App\Ai\Exceptions\ClientErrorException;
use App\Ai\Exceptions\InvalidStructuredOutputException;
use App\Ai\Exceptions\RateLimitedException;
use App\Ai\Exceptions\RefusalException;
use App\Ai\Exceptions\TransientServerException;
use App\Ai\FakeClaudeGateway;
use App\Ai\StructuredRequest;
use App\Ai\StructuredResult;

/*
|--------------------------------------------------------------------------
| FakeClaudeGateway — the AI seam test double (TEST_PLAN.md §3.3)
|--------------------------------------------------------------------------
|
| Pure unit tests: the fake never needs the Laravel app or the SDK. They pin
| the behaviour every downstream Sprint 2 test relies on — scripted successes,
| every failure branch of §4.1, FIFO ordering (retry flows), and a sticky
| outage mode (FR-1.5).
|
*/

function fakeRequest(string $model = 'claude-opus-4-8', int $maxTokens = 1000): StructuredRequest
{
    return new StructuredRequest(
        model: $model,
        system: 'You are a triage classifier.',
        userContent: 'My June invoice was charged twice.',
        schema: ['type' => 'object', 'additionalProperties' => false],
        schemaName: 'triage',
        maxTokens: $maxTokens,
    );
}

it('returns scripted structured data with usage echoing the requested model', function () {
    $gateway = (new FakeClaudeGateway)->willReturn(['category' => ['value' => 'billing']]);

    $result = $gateway->structured(fakeRequest(model: 'claude-haiku-4-5'));

    expect($result)->toBeInstanceOf(StructuredResult::class)
        ->and($result->data)->toBe(['category' => ['value' => 'billing']])
        ->and($result->usage->model)->toBe('claude-haiku-4-5')
        ->and($result->usage->stopReason)->toBe('end_turn');
});

it('records every request for later assertions', function () {
    $gateway = (new FakeClaudeGateway)->alwaysReturn(['ok' => true]);

    $gateway->structured(fakeRequest(model: 'claude-opus-4-8', maxTokens: 1000));
    $gateway->structured(fakeRequest(model: 'claude-haiku-4-5', maxTokens: 512));

    expect($gateway->callCount())->toBe(2)
        ->and($gateway->requests[0]->model)->toBe('claude-opus-4-8')
        ->and($gateway->requests[0]->maxTokens)->toBe(1000)
        ->and($gateway->requests[1]->model)->toBe('claude-haiku-4-5');
});

it('consumes scripted outcomes in FIFO order — throw once, then return (drives retry flows)', function () {
    $gateway = (new FakeClaudeGateway)
        ->willThrow(new InvalidStructuredOutputException)
        ->willReturn(['category' => ['value' => 'billing']]);

    expect(fn () => $gateway->structured(fakeRequest()))
        ->toThrow(InvalidStructuredOutputException::class);

    $result = $gateway->structured(fakeRequest());

    expect($result->data)->toBe(['category' => ['value' => 'billing']])
        ->and($gateway->callCount())->toBe(2);
});

it('throws the configured failure for each §4.1 branch', function (ClaudeException $exception) {
    $gateway = (new FakeClaudeGateway)->willThrow($exception);

    expect(fn () => $gateway->structured(fakeRequest()))->toThrow($exception::class);
})->with([
    'rate limit' => [new RateLimitedException],
    '5xx' => [new TransientServerException],
    '4xx' => [new ClientErrorException],
    'refusal' => [new RefusalException],
    'invalid output' => [new InvalidStructuredOutputException],
]);

it('simulates a provider outage — every call throws (supports FR-1.5 / TC-INT-07)', function () {
    $gateway = (new FakeClaudeGateway)->alwaysThrow(new TransientServerException('provider down'));

    expect(fn () => $gateway->structured(fakeRequest()))->toThrow(TransientServerException::class)
        ->and(fn () => $gateway->structured(fakeRequest()))->toThrow(TransientServerException::class);
});

it('fails loudly on an unscripted call', function () {
    $gateway = new FakeClaudeGateway;

    expect(fn () => $gateway->structured(fakeRequest()))->toThrow(LogicException::class);
});

it('carries retryAfterSeconds on a rate-limit failure', function () {
    $exception = new RateLimitedException('slow down', retryAfterSeconds: 30);

    expect($exception->retryAfterSeconds)->toBe(30)
        ->and($exception->retryable())->toBeTrue();
});

it('flags which failures are retryable (§4.1 routing)', function (ClaudeException $exception, bool $retryable) {
    expect($exception->retryable())->toBe($retryable);
})->with([
    'rate limit → retry' => [new RateLimitedException, true],
    '5xx → retry' => [new TransientServerException, true],
    '4xx → manual' => [new ClientErrorException, false],
    'refusal → manual' => [new RefusalException, false],
    'invalid output → manual (after one retry)' => [new InvalidStructuredOutputException, false],
]);
