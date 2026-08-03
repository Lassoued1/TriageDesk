<?php

declare(strict_types=1);

namespace App\Ai;

use App\Ai\Exceptions\ClaudeException;

/**
 * The single seam through which the application talks to Claude
 * (SPECIFICATION.md §4.1, invariant #3). No code outside App\Ai may call the
 * Anthropic SDK directly; the arch test TC-ARC-01 enforces this.
 *
 * Implementations translate the SDK's typed exception chain into the domain
 * exceptions under App\Ai\Exceptions, so downstream callers (jobs, Livewire)
 * can branch on retry-vs-manual routing without importing Anthropic\.
 *
 * Streaming (reply drafts, §4.4) is deliberately out of scope here; it lands
 * with the drafting pipeline in a later sprint.
 */
interface ClaudeGateway
{
    /**
     * Run one structured-output completion (triage classification, §4.3).
     *
     * The returned data is guaranteed to be valid JSON conforming to
     * $request->schema; an unparseable or non-conforming response raises
     * InvalidStructuredOutputException so the caller can retry once (§4.1).
     *
     * @throws ClaudeException on any provider or contract failure
     */
    public function structured(StructuredRequest $request): StructuredResult;
}
