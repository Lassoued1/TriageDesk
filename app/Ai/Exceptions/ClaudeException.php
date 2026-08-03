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
}
