<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Support\CsvDownload;
use App\Support\Metrics\AiMetrics;
use App\Support\Metrics\CostMetrics;
use App\Support\Metrics\MetricWindow;
use App\Support\Metrics\OpsMetrics;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dashboard CSV export (FR-5.4): every S7 figure for one window, in long format
 * (`section, metric, label, value`).
 *
 * Long rather than wide because the three dashboards have three different
 * shapes — scalars, daily series and breakdowns — and forcing them into one
 * header row would produce a grid that is mostly empty. Long format pivots.
 */
final class ExportMetricsController extends Controller
{
    public function __invoke(Request $request, OpsMetrics $ops, AiMetrics $ai, CostMetrics $cost): StreamedResponse
    {
        Gate::authorize(Capability::ViewTickets->value);

        $requested = $request->query('days');
        $days = MetricWindow::days(is_numeric($requested) ? (int) $requested : null);

        return CsvDownload::make(
            'metrics-'.$days.'d-'.now()->format('Y-m-d').'.csv',
            ['section', 'metric', 'label', 'value'],
            // Built before the response opens, unlike the ticket export: the row
            // count is bounded by the window, so a failing aggregate should be
            // an error page rather than a file that stops halfway and looks
            // complete.
            $this->rows($days, MetricWindow::since($days), $ops, $ai, $cost),
        );
    }

    /**
     * @return list<array<int, string|int|float|null>>
     */
    private function rows(int $days, CarbonInterface $since, OpsMetrics $ops, AiMetrics $ai, CostMetrics $cost): array
    {
        // The file states its own window: a CSV on a shared drive is read months
        // later by someone who no longer knows which range it covered.
        $rows = [
            ['meta', 'window_days', '', $days],
            ['meta', 'window_start', '', $since->toIso8601String()],
            ['meta', 'generated_at', '', now()->toIso8601String()],
            // Blank, never 0, when a figure has no answer — the same rule the
            // dashboard's em dash follows. Zero minutes reads as "instant".
            ['ops', 'median_first_response_minutes', '', $ops->medianFirstResponseMinutes($since)],
            ['ops', 'median_resolution_minutes', '', $ops->medianResolutionMinutes($since)],
            ['ops', 'sla_compliance_pct', '', $ops->slaCompliance($since)],
        ];

        foreach ($ops->volumeByDay($since) as $day) {
            $rows[] = ['ops', 'tickets_opened', $day['date'], $day['count']];
        }

        foreach ($ops->volumeByCategory($since) as $slice) {
            $rows[] = ['ops', 'tickets_by_category', $slice['label'], $slice['count']];
        }

        foreach ($ops->volumeByPriority($since) as $slice) {
            $rows[] = ['ops', 'tickets_by_priority', $slice['label'], $slice['count']];
        }

        $rows[] = ['ai', 'acceptance_rate_pct', '', $ai->acceptanceRate($since)];
        $rows[] = ['ai', 'manual_triage_rate_pct', '', $ai->manualTriageRate($since)];

        foreach ($ai->confidenceDistribution($since) as $bucket) {
            $rows[] = ['ai', 'triage_confidence', $bucket['label'], $bucket['count']];
        }

        $rows[] = ['cost', 'total_eur', '', $cost->totalCost($since)];
        $rows[] = ['cost', 'eur_per_ticket', '', $cost->averageCostPerTicket($since)];
        $rows[] = ['cost', 'cache_hit_pct', '', $cost->cacheHitRate($since)];

        foreach ($cost->perDay($since) as $day) {
            $rows[] = ['cost', 'eur', $day['date'], $day['cost']];
            $rows[] = ['cost', 'tokens', $day['date'], $day['tokens']];
        }

        return $rows;
    }
}
