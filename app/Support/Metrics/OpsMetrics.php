<?php

declare(strict_types=1);

namespace App\Support\Metrics;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Operations figures for S7 (FR-5.1).
 *
 * Medians, not averages: one ticket answered three weeks late drags a mean far
 * enough to make a healthy queue look broken, which is exactly the number a
 * lead would act on.
 */
final class OpsMetrics
{
    /**
     * Tickets opened per day, zero-filled so a quiet day is a gap in the chart
     * rather than a missing bar that silently shortens the axis.
     *
     * @return list<array{date: string, count: int}>
     */
    public function volumeByDay(CarbonInterface $since): array
    {
        $counts = [];

        foreach (DB::select(
            'SELECT to_char(created_at::date, \'YYYY-MM-DD\') AS day, count(*) AS total
             FROM tickets WHERE created_at >= ? GROUP BY 1',
            [$since]
        ) as $row) {
            $columns = (array) $row;
            $counts[(string) $columns['day']] = (int) $columns['total'];
        }

        $series = [];
        $cursor = $since->copy()->startOfDay();
        $today = now()->startOfDay();

        while ($cursor->lessThanOrEqualTo($today)) {
            $key = $cursor->format('Y-m-d');
            $series[] = ['date' => $key, 'count' => $counts[$key] ?? 0];
            $cursor = $cursor->addDay();
        }

        return $series;
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    public function volumeByCategory(CarbonInterface $since): array
    {
        return $this->labelledCounts(
            'SELECT coalesce(c.name, \'—\') AS label, count(*) AS total
             FROM tickets t LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.created_at >= ? GROUP BY 1 ORDER BY 2 DESC',
            $since,
        );
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    public function volumeByPriority(CarbonInterface $since): array
    {
        return $this->labelledCounts(
            'SELECT coalesce(priority, \'—\') AS label, count(*) AS total
             FROM tickets WHERE created_at >= ? GROUP BY 1 ORDER BY 1',
            $since,
        );
    }

    /**
     * Median minutes from arrival to first response, or null when nothing in
     * the period has been answered yet.
     */
    public function medianFirstResponseMinutes(CarbonInterface $since): ?float
    {
        return $this->medianMinutes('first_response_at', $since);
    }

    public function medianResolutionMinutes(CarbonInterface $since): ?float
    {
        return $this->medianMinutes('resolved_at', $since);
    }

    /**
     * Share of tracked tickets answered inside their target, as a percentage.
     *
     * Only tickets whose outcome is settled count: one still inside its window
     * is neither a success nor a failure yet, and counting it either way would
     * make the figure swing with the time of day rather than with the work.
     */
    public function slaCompliance(CarbonInterface $since): ?float
    {
        $row = DB::selectOne(
            'SELECT
                count(*) FILTER (WHERE first_response_at IS NOT NULL AND first_response_at <= sla_due_at) AS met,
                count(*) FILTER (WHERE
                    (first_response_at IS NOT NULL AND first_response_at > sla_due_at)
                    OR (first_response_at IS NULL AND sla_due_at < now())
                ) AS breached
             FROM tickets
             WHERE sla_due_at IS NOT NULL AND created_at >= ?',
            [$since],
        );

        $columns = (array) $row;
        $met = (int) ($columns['met'] ?? 0);
        $settled = $met + (int) ($columns['breached'] ?? 0);

        return $settled === 0 ? null : round($met / $settled * 100, 1);
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    private function labelledCounts(string $sql, CarbonInterface $since): array
    {
        $rows = [];

        foreach (DB::select($sql, [$since]) as $row) {
            $columns = (array) $row;
            $rows[] = ['label' => (string) $columns['label'], 'count' => (int) $columns['total']];
        }

        return $rows;
    }

    private function medianMinutes(string $column, CarbonInterface $since): ?float
    {
        // Whitelisted rather than interpolated on trust: both call sites pass a
        // literal today, and an unlisted third one now fails loudly instead of
        // reaching the query builder.
        $column = match ($column) {
            'first_response_at', 'resolved_at' => $column,
            default => throw new InvalidArgumentException("Cannot take a median over {$column}."),
        };

        // percentile_cont interpolates, which is what a median of an even-sized
        // set should do; a hand-rolled sort in PHP would pull every row.
        $row = DB::selectOne(
            "SELECT percentile_cont(0.5) WITHIN GROUP (
                 ORDER BY extract(epoch FROM ({$column} - created_at)) / 60
             ) AS median
             FROM tickets
             WHERE {$column} IS NOT NULL AND created_at >= ?",
            [$since],
        );

        $median = ((array) $row)['median'] ?? null;

        return $median === null ? null : round((float) $median, 1);
    }
}
