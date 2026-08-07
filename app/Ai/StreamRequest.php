<?php

declare(strict_types=1);

namespace App\Ai;

use App\Enums\AiCallPurpose;

/**
 * A single streaming completion (§4.4) — the reply-draft counterpart to
 * StructuredRequest.
 *
 * No schema: a draft is prose the agent reads and edits, not data the
 * application parses. Invariant #4 ("structured outputs only") is about never
 * extracting fields from free text; here the text *is* the product, and the
 * only consumer is a human (FR-4.3 / FR-4.5).
 *
 * Assembly is stable-first (§4.5): the frozen $system prefix carries the
 * cacheControl breakpoint at its end when $cache is true, and $userContent —
 * retrieved articles then the ticket — comes last.
 */
final readonly class StreamRequest
{
    public function __construct(
        public string $model,
        public string $system,
        public string $userContent,
        public int $maxTokens,
        public bool $cache = true,
        public AiCallPurpose $purpose = AiCallPurpose::Draft,
    ) {}
}
