<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * The outcome of a streaming completion (§4.4): the full text that was streamed,
 * plus the usage the provider reported once the stream closed.
 *
 * Deltas reach the caller through the callback passed to
 * ClaudeGateway::stream(); this is what remains after the stream ends — what
 * gets persisted as the draft and logged to ai_calls.
 */
final readonly class StreamedResult
{
    public function __construct(
        public string $text,
        public Usage $usage,
        public ?string $aiCallId = null,
    ) {}

    public function withAiCallId(string $aiCallId): self
    {
        return new self($this->text, $this->usage, $aiCallId);
    }
}
