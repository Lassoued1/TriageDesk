<?php

declare(strict_types=1);

namespace App\Support\Metrics;

use App\Enums\TriageOutcome;
use App\Support\Similarity;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * How useful the AI actually is (FR-5.2) — the honesty half of the dashboard
 * (§12.3). These numbers are allowed to look bad.
 */
final class AiMetrics
{
    /**
     * Share of sent replies the agent did not meaningfully edit, as a
     * percentage; null when nothing has been sent yet.
     *
     * The threshold is Similarity's, not a copy of it: "unedited" must mean the
     * same thing here as it does at send time (FR-4.7).
     */
    public function acceptanceRate(CarbonInterface $since): ?float
    {
        $row = DB::selectOne(
            'SELECT count(*) AS sent, count(*) FILTER (WHERE similarity >= ?) AS accepted
             FROM reply_drafts
             WHERE sent_text IS NOT NULL AND created_at >= ?',
            [Similarity::UNEDITED_THRESHOLD, $since],
        );

        $columns = (array) $row;
        $sent = (int) ($columns['sent'] ?? 0);

        return $sent === 0 ? null : round((int) ($columns['accepted'] ?? 0) / $sent * 100, 1);
    }

    /**
     * Triage confidence spread, in the same buckets the golden harness scores
     * with, so a dashboard reading and a regression report can be compared
     * without mentally re-bucketing one of them.
     *
     * @return list<array{label: string, count: int}>
     */
    public function confidenceDistribution(CarbonInterface $since): array
    {
        $bounds = [[0.0, 0.70], [0.70, 0.80], [0.80, 0.90], [0.90, 1.01]];
        $buckets = [];

        foreach ($bounds as [$low, $high]) {
            $count = DB::table('triage_results')
                ->whereNotNull('min_confidence')
                ->where('created_at', '>=', $since)
                ->where('min_confidence', '>=', $low)
                ->where('min_confidence', '<', $high)
                ->count();

            $buckets[] = [
                'label' => sprintf('%.2f–%.2f', $low, min($high, 1.0)),
                'count' => $count,
            ];
        }

        return $buckets;
    }

    /**
     * Share of triage runs that could not label the ticket on their own, as a
     * percentage — low confidence, invalid output or an outright failure.
     *
     * Measured over runs rather than tickets: a re-run that succeeds is a
     * genuine recovery, and counting only the ticket's final state would hide
     * how often the first attempt needed a human.
     */
    public function manualTriageRate(CarbonInterface $since): ?float
    {
        $row = DB::selectOne(
            'SELECT count(*) AS runs, count(*) FILTER (WHERE outcome <> ?) AS manual
             FROM triage_results WHERE created_at >= ?',
            [TriageOutcome::Applied->value, $since],
        );

        $columns = (array) $row;
        $runs = (int) ($columns['runs'] ?? 0);

        return $runs === 0 ? null : round((int) ($columns['manual'] ?? 0) / $runs * 100, 1);
    }
}
