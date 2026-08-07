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
 * Both call shapes live behind this one seam so that every Claude call — not
 * just the structured ones — is logged and fakeable (invariant #3).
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

    /**
     * Stream one completion (reply drafting, §4.4).
     *
     * $onDelta is invoked with each text fragment as it arrives, which is what
     * lets the SSE endpoint (FR-4.3) push tokens to the browser while the
     * response is still being generated. A callback rather than a generator on
     * purpose: the result — and therefore the ai_calls row — is produced only
     * once the stream has completed, so logging cannot depend on a consumer
     * remembering to drain an iterator.
     *
     * The returned text is the concatenation of every delta passed to $onDelta.
     *
     * @param  \Closure(string): void  $onDelta
     *
     * @throws ClaudeException on any provider failure, including mid-stream
     */
    public function stream(StreamRequest $request, \Closure $onDelta): StreamedResult;
}
