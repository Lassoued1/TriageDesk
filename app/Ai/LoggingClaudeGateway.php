<?php

declare(strict_types=1);

namespace App\Ai;

use App\Ai\Exceptions\ClaudeException;
use App\Ai\Exceptions\ClientErrorException;
use App\Ai\Exceptions\InvalidStructuredOutputException;
use App\Ai\Exceptions\RateLimitedException;
use App\Ai\Exceptions\RefusalException;
use App\Ai\Exceptions\TransientServerException;
use App\Enums\AiCallStatus;
use App\Models\AiCall;
use Closure;

/**
 * Decorator that writes one ai_calls row for every call routed through the
 * gateway seam (SPECIFICATION.md §4.1 "all calls share logging"; FR-2.4).
 *
 * Wraps any ClaudeGateway — the SDK gateway in production, the fake in tests —
 * so cost/token/latency logging is identical regardless of the backend. The
 * inner call's outcome is recorded (ok / invalid_output / refusal / error) and
 * then re-raised unchanged, so error routing (§4.1) is unaffected.
 */
final class LoggingClaudeGateway implements ClaudeGateway
{
    public function __construct(
        private readonly ClaudeGateway $inner,
        private readonly CostCalculator $cost,
    ) {}

    public function structured(StructuredRequest $request): StructuredResult
    {
        $startedAt = hrtime(true);

        try {
            $result = $this->inner->structured($request);
        } catch (InvalidStructuredOutputException $e) {
            $e->aiCallId = $this->record($request, AiCallStatus::InvalidOutput, $this->elapsedMs($startedAt), null, null);
            throw $e;
        } catch (RefusalException $e) {
            $e->aiCallId = $this->record($request, AiCallStatus::Refusal, $this->elapsedMs($startedAt), null, null);
            throw $e;
        } catch (ClaudeException $e) {
            $e->aiCallId = $this->record($request, AiCallStatus::Error, $this->elapsedMs($startedAt), null, $this->errorCode($e));
            throw $e;
        }

        $callId = $this->record($request, AiCallStatus::Ok, $this->elapsedMs($startedAt), $result->usage, null);

        return $result->withAiCallId($callId);
    }

    public function stream(StreamRequest $request, Closure $onDelta): StreamedResult
    {
        $startedAt = hrtime(true);

        try {
            $result = $this->inner->stream($request, $onDelta);
        } catch (RefusalException $e) {
            $e->aiCallId = $this->record($request, AiCallStatus::Refusal, $this->elapsedMs($startedAt), null, null);
            throw $e;
        } catch (ClaudeException $e) {
            // A stream can fail after some tokens have already reached the
            // agent's editor; the row is still written, so a half-delivered
            // draft is visible in the cost log rather than silently free.
            $e->aiCallId = $this->record($request, AiCallStatus::Error, $this->elapsedMs($startedAt), null, $this->errorCode($e));
            throw $e;
        }

        $callId = $this->record($request, AiCallStatus::Ok, $this->elapsedMs($startedAt), $result->usage, null);

        return $result->withAiCallId($callId);
    }

    /**
     * @return string the id of the ai_calls row written for this call
     */
    private function record(
        StructuredRequest|StreamRequest $request,
        AiCallStatus $status,
        int $latencyMs,
        ?Usage $usage,
        ?string $errorCode,
    ): string {
        $inputTokens = $usage->inputTokens ?? 0;
        $outputTokens = $usage->outputTokens ?? 0;
        $cacheReadTokens = $usage->cacheReadInputTokens ?? 0;
        $cacheWriteTokens = $usage->cacheCreationInputTokens ?? 0;

        $call = AiCall::create([
            'purpose' => $request->purpose,
            'model' => $request->model,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cache_read_tokens' => $cacheReadTokens,
            'cache_write_tokens' => $cacheWriteTokens,
            'cost_eur' => $this->cost->costEur(
                $request->model,
                $inputTokens,
                $outputTokens,
                $cacheReadTokens,
                $cacheWriteTokens,
            ),
            'latency_ms' => $latencyMs,
            'status' => $status,
            'error_code' => $errorCode,
        ]);

        return $call->id;
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) ((hrtime(true) - $startedAt) / 1_000_000);
    }

    private function errorCode(ClaudeException $e): string
    {
        return match (true) {
            $e instanceof RateLimitedException => 'rate_limited',
            $e instanceof TransientServerException => 'transient_server',
            $e instanceof ClientErrorException => 'client_error',
            default => 'error',
        };
    }
}
