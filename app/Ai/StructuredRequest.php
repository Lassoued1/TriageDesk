<?php

declare(strict_types=1);

namespace App\Ai;

use App\Enums\AiCallPurpose;

/**
 * A single structured-output request to Claude (§4.3).
 *
 * The prompt is assembled stable-first (§4.5): the frozen $system prefix
 * (policy, tone, output contract) is cacheable and carries the cacheControl
 * breakpoint at its end when $cache is true; per-ticket $userContent comes
 * last so the cache prefix stays stable across tickets.
 *
 * $purpose classifies the call for the ai_calls audit log (FR-2.4).
 */
final readonly class StructuredRequest
{
    /**
     * @param  array<string, mixed>  $schema  strict JSON schema (additionalProperties:false)
     */
    public function __construct(
        public string $model,
        public string $system,
        public string $userContent,
        public array $schema,
        public string $schemaName,
        public int $maxTokens,
        public bool $cache = true,
        public AiCallPurpose $purpose = AiCallPurpose::Triage,
    ) {}
}
