<?php

declare(strict_types=1);

namespace App\Ai\Exceptions;

/**
 * The model declined to answer — stop_reason "refusal" (§4.1). Not retryable;
 * routes the ticket to the manual triage queue.
 */
final class RefusalException extends ClaudeException
{
    public function errorCode(): string
    {
        return 'refusal';
    }
}
