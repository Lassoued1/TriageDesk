<?php

declare(strict_types=1);

namespace App\Ai\Exceptions;

/**
 * The model returned output that could not be parsed or did not conform to the
 * requested schema (§4.3). The caller retries exactly once; a second failure
 * routes the ticket to the manual queue with outcome "invalid_output"
 * (TC-TRI-02 / TC-TRI-03).
 */
final class InvalidStructuredOutputException extends ClaudeException
{
    public function errorCode(): string
    {
        return 'invalid_output';
    }
}
