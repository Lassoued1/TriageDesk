<?php

declare(strict_types=1);

namespace App\Ai\Exceptions;

/**
 * The provider returned a non-retryable 4xx error — bad request, auth,
 * unsupported model (§4.1). Fails fast to the manual triage queue.
 */
final class ClientErrorException extends ClaudeException
{
    public function errorCode(): string
    {
        return 'client_error';
    }
}
