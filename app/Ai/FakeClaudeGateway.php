<?php

declare(strict_types=1);

namespace App\Ai;

use App\Ai\Exceptions\ClaudeException;
use LogicException;

/**
 * Test double for the ClaudeGateway seam (TEST_PLAN.md §3.3).
 *
 * Scriptable per call: enqueue successes with willReturn() and failures with
 * willThrow(), or set a sticky outcome with alwaysReturn()/alwaysThrow() to
 * simulate a steady state (e.g. a provider outage → FR-1.5 / TC-INT-07).
 * Scripted outcomes are consumed in FIFO order, so retry flows can be driven
 * precisely (throw once, then return → TC-TRI-02). Every request is recorded
 * on $requests for assertions.
 *
 * Lives in App\Ai so it never needs — and never touches — the Anthropic SDK.
 */
final class FakeClaudeGateway implements ClaudeGateway
{
    /**
     * Requests received, in order — assert model, caps and call count here.
     *
     * @var list<StructuredRequest>
     */
    public array $requests = [];

    /**
     * Queued outcomes, consumed one per call before falling back to $sticky.
     *
     * @var list<ClaudeException|array{data: array<string, mixed>, usage: Usage|null}>
     */
    private array $script = [];

    /**
     * Fallback outcome once the queue is empty.
     *
     * @var ClaudeException|array{data: array<string, mixed>, usage: Usage|null}|null
     */
    private ClaudeException|array|null $sticky = null;

    /**
     * Enqueue one successful structured response.
     *
     * @param  array<string, mixed>  $data
     */
    public function willReturn(array $data, ?Usage $usage = null): self
    {
        $this->script[] = ['data' => $data, 'usage' => $usage];

        return $this;
    }

    /**
     * Enqueue one failure.
     */
    public function willThrow(ClaudeException $exception): self
    {
        $this->script[] = $exception;

        return $this;
    }

    /**
     * Return the same response for every unscripted call.
     *
     * @param  array<string, mixed>  $data
     */
    public function alwaysReturn(array $data, ?Usage $usage = null): self
    {
        $this->sticky = ['data' => $data, 'usage' => $usage];

        return $this;
    }

    /**
     * Throw the same failure for every unscripted call — e.g. an outage.
     */
    public function alwaysThrow(ClaudeException $exception): self
    {
        $this->sticky = $exception;

        return $this;
    }

    public function structured(StructuredRequest $request): StructuredResult
    {
        $this->requests[] = $request;

        $outcome = array_shift($this->script) ?? $this->sticky;

        if ($outcome === null) {
            throw new LogicException(
                'FakeClaudeGateway received an unscripted call. Configure an outcome with '
                .'willReturn(), willThrow(), alwaysReturn() or alwaysThrow().'
            );
        }

        if ($outcome instanceof ClaudeException) {
            throw $outcome;
        }

        return new StructuredResult(
            $outcome['data'],
            $outcome['usage'] ?? $this->syntheticUsage($request->model),
        );
    }

    /**
     * Number of calls received so far.
     */
    public function callCount(): int
    {
        return count($this->requests);
    }

    private function syntheticUsage(string $model): Usage
    {
        return new Usage(
            model: $model,
            inputTokens: 100,
            outputTokens: 50,
            cacheReadInputTokens: 0,
            cacheCreationInputTokens: 0,
            latencyMs: 0,
            stopReason: 'end_turn',
        );
    }
}
