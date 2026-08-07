<?php

declare(strict_types=1);

namespace App\Ai\Exceptions;

/**
 * The provider returned a 5xx error (§4.1). Retryable — the queue retries
 * with exponential backoff (NFR-2).
 */
final class TransientServerException extends ClaudeException
{
    public function retryable(): bool
    {
        return true;
    }

    public function errorCode(): string
    {
        return 'transient_server';
    }
}
