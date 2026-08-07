<?php

declare(strict_types=1);

namespace App\Ai\Exceptions;

use RuntimeException;

/**
 * Base class for every failure surfaced by a ClaudeGateway (§4.1).
 *
 * The real gateway translates the SDK's typed exception chain into these so
 * that callers outside App\Ai can route on them (retry vs manual queue)
 * without importing the Anthropic\ namespace (TC-ARC-01).
 */
abstract class ClaudeException extends RuntimeException
{
    /**
     * The ai_calls row logged for the failed call (FR-2.4), set by
     * LoggingClaudeGateway so callers can link their audit rows to it.
     */
    public ?string $aiCallId = null;

    /**
     * Whether re-issuing the same request could plausibly succeed.
     *
     * Transient conditions (rate limits, 5xx) are retryable; contract and
     * policy failures (4xx, refusal, invalid output) are not — the caller
     * routes those to the manual triage queue (§4.1).
     */
    public function retryable(): bool
    {
        return false;
    }

    /**
     * Stable machine-readable code for this failure.
     *
     * Written to ai_calls.error_code (§6.4) and sent to the browser in the SSE
     * `error` event (§6.5), so it lives on the exception rather than being
     * mapped separately in each place and drifting.
     */
    public function errorCode(): string
    {
        return 'error';
    }
}
