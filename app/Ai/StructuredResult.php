<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * The outcome of a successful structured-output completion (§4.3).
 *
 * $data is parsed, schema-conforming JSON — the application never sees or
 * parses free text from the model (invariant #4).
 *
 * $aiCallId is the ai_calls row written for this call (FR-2.4); it is set by
 * LoggingClaudeGateway so callers can link their own audit rows to the call.
 */
final readonly class StructuredResult
{
    /**
     * @param  array<string, mixed>  $data  schema-conforming structured output
     */
    public function __construct(
        public array $data,
        public Usage $usage,
        public ?string $aiCallId = null,
    ) {}

    public function withAiCallId(string $aiCallId): self
    {
        return new self($this->data, $this->usage, $aiCallId);
    }
}
