<?php

declare(strict_types=1);

namespace App\Ai;

use InvalidArgumentException;

/**
 * Computes the euro cost of a Claude call from token counts, the per-MTok USD
 * prices and the fixed USD->EUR rate (SPECIFICATION.md §4.6).
 *
 * Pure and deterministic — no framework, no I/O — so cost is unit-testable
 * (TEST_PLAN.md §3.2). Prices and rate are injected from config/ai.php by the
 * container binding.
 */
final class CostCalculator
{
    /**
     * @param  array<array-key, mixed>  $prices  per-model USD price per MTok, keyed by model id
     */
    public function __construct(
        private readonly array $prices,
        private readonly float $usdEurRate,
    ) {}

    /**
     * Euro cost, rounded to 5 decimals to match ai_calls.cost_eur numeric(10,5).
     */
    public function costEur(
        string $model,
        int $inputTokens,
        int $outputTokens,
        int $cacheReadTokens,
        int $cacheWriteTokens,
    ): float {
        $usd = (
            $inputTokens * $this->price($model, 'input')
            + $outputTokens * $this->price($model, 'output')
            + $cacheReadTokens * $this->price($model, 'cache_read')
            + $cacheWriteTokens * $this->price($model, 'cache_write')
        ) / 1_000_000;

        return round($usd * $this->usdEurRate, 5);
    }

    /**
     * The USD price per MTok for one component of a model, or a hard failure —
     * an unpriced model is a config bug, not a silent zero (§4.2).
     */
    private function price(string $model, string $component): float
    {
        $modelPrices = $this->prices[$model] ?? null;

        if (! is_array($modelPrices) || ! isset($modelPrices[$component]) || ! is_numeric($modelPrices[$component])) {
            throw new InvalidArgumentException("Missing AI price [{$component}] for model [{$model}] in config/ai.php.");
        }

        return (float) $modelPrices[$component];
    }
}
