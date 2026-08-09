<?php

declare(strict_types=1);

namespace App\Support\Metrics;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * What the AI costs (FR-5.3), read straight from `ai_calls` — the ledger every
 * call writes through the gateway decorator, so nothing can spend without
 * appearing here.
 */
final class CostMetrics
{
    /**
     * Tokens and euros per day, zero-filled across the window.
     *
     * @return list<array{date: string, tokens: int, cost: float}>
     */
    public function perDay(CarbonInterface $since): array
    {
        $rows = [];

        foreach (DB::select(
            'SELECT to_char(created_at::date, \'YYYY-MM-DD\') AS day,
                    sum(input_tokens + output_tokens + cache_read_tokens) AS tokens,
                    sum(cost_eur) AS cost
             FROM ai_calls WHERE created_at >= ? GROUP BY 1',
            [$since]
        ) as $row) {
            $columns = (array) $row;
            $rows[(string) $columns['day']] = [
                'tokens' => (int) $columns['tokens'],
                'cost' => round((float) $columns['cost'], 5),
            ];
        }

        $series = [];
        $cursor = $since->copy()->startOfDay();
        $today = now()->startOfDay();

        while ($cursor->lessThanOrEqualTo($today)) {
            $key = $cursor->format('Y-m-d');
            $series[] = [
                'date' => $key,
                'tokens' => $rows[$key]['tokens'] ?? 0,
                'cost' => $rows[$key]['cost'] ?? 0.0,
            ];
            $cursor = $cursor->addDay();
        }

        return $series;
    }

    public function totalCost(CarbonInterface $since): float
    {
        return round((float) DB::table('ai_calls')->where('created_at', '>=', $since)->sum('cost_eur'), 5);
    }

    /**
     * Total AI spend divided by tickets opened in the same window.
     *
     * Spend per ticket, not spend attributed to a ticket: `ai_calls` carries no
     * ticket id (§6.4), so a ticket triaged three times and never drafted for
     * is averaged in with the rest. That is the figure a lead wants — what the
     * AI costs per unit of work — but it is not a per-ticket bill.
     */
    public function averageCostPerTicket(CarbonInterface $since): ?float
    {
        $tickets = DB::table('tickets')->where('created_at', '>=', $since)->count();

        return $tickets === 0 ? null : round($this->totalCost($since) / $tickets, 5);
    }

    /**
     * Share of prompt tokens served from the provider's cache, as a percentage.
     *
     * Expect zero for now, and that is a true reading rather than a broken one:
     * the provider only caches a prefix above a model-dependent minimum (~1k
     * tokens on the Opus tier) and our system prompts are well under it, so the
     * breakpoint is accepted and silently ignored (§4.5). The metric will move
     * when the prompts grow, not when this query changes.
     */
    public function cacheHitRate(CarbonInterface $since): ?float
    {
        $row = DB::selectOne(
            'SELECT sum(cache_read_tokens) AS cached, sum(input_tokens) AS fresh
             FROM ai_calls WHERE created_at >= ?',
            [$since],
        );

        $columns = (array) $row;
        $cached = (int) ($columns['cached'] ?? 0);
        $prompt = $cached + (int) ($columns['fresh'] ?? 0);

        return $prompt === 0 ? null : round($cached / $prompt * 100, 1);
    }
}
