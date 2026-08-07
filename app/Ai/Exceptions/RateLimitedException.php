<?php

declare(strict_types=1);

namespace App\Ai\Exceptions;

/**
 * The provider returned HTTP 429 (§4.1). Retryable — the queue backs off and
 * retries, honouring $retryAfterSeconds when the provider supplies it.
 */
final class RateLimitedException extends ClaudeException
{
    public function __construct(
        string $message = 'Claude rate limit exceeded.',
        public readonly ?int $retryAfterSeconds = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function retryable(): bool
    {
        return true;
    }

    public function errorCode(): string
    {
        return 'rate_limited';
    }
}
