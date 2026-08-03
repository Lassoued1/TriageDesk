<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * Raw usage metadata returned with every Claude call (§4.1, FR-2.4).
 *
 * Deliberately raw: token counts, cache reads, latency and stop reason as
 * reported by the provider. Cost in euros is derived downstream (task 2.2)
 * from the per-MTok pricing and usd_eur_rate in config/ai.php, never here —
 * so pricing changes stay a reviewed config edit.
 */
final readonly class Usage
{
    public function __construct(
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $cacheReadInputTokens,
        public int $cacheCreationInputTokens,
        public int $latencyMs,
        public string $stopReason,
    ) {}
}
