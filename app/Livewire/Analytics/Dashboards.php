<?php

declare(strict_types=1);

namespace App\Livewire\Analytics;

use App\Enums\Capability;
use App\Support\Metrics\AiMetrics;
use App\Support\Metrics\CostMetrics;
use App\Support\Metrics\MetricWindow;
use App\Support\Metrics\OpsMetrics;
use App\Support\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * S7 dashboards (FR-5.1–5.3): Ops, AI and Cost.
 *
 * Read-only, so guests reach it too (§6.7) — the demo's whole argument is that
 * the project measures its own usefulness in public (§12.3).
 */
#[Layout('components.layouts.app')]
final class Dashboards extends Component
{
    use AuthorizesRequests;

    #[Url]
    public string $tab = 'ops';

    #[Url]
    public int $days = 30;

    public function mount(): void
    {
        $this->authorize(Capability::ViewTickets->value);
    }

    /**
     * @return list<int>
     */
    public function windows(): array
    {
        return MetricWindow::OPTIONS;
    }

    public function render(OpsMetrics $ops, AiMetrics $ai, CostMetrics $cost): View
    {
        $tab = in_array($this->tab, ['ops', 'ai', 'cost'], true) ? $this->tab : 'ops';
        $days = MetricWindow::days($this->days);
        $since = MetricWindow::since($days);

        // Only the visible tab is queried: three dashboards' worth of
        // aggregation on every render would make switching windows sluggish for
        // numbers nobody is looking at.
        $data = match ($tab) {
            'ai' => [
                'acceptanceRate' => $ai->acceptanceRate($since),
                'confidence' => $ai->confidenceDistribution($since),
                'manualTriageRate' => $ai->manualTriageRate($since),
            ],
            'cost' => [
                'perDay' => $cost->perDay($since),
                'totalCost' => $cost->totalCost($since),
                'averageCostPerTicket' => $cost->averageCostPerTicket($since),
                'cacheHitRate' => $cost->cacheHitRate($since),
                // Recomputed on render rather than stored by the hourly command:
                // a banner driven by a flag would keep shouting after the day
                // rolled over, or stay quiet for an hour after spend spiked.
                'costAlarm' => $this->alarm($cost),
            ],
            default => [
                'volumeByDay' => $ops->volumeByDay($since),
                'volumeByCategory' => $ops->volumeByCategory($since),
                'volumeByPriority' => $ops->volumeByPriority($since),
                'medianFrt' => $ops->medianFirstResponseMinutes($since),
                'medianResolution' => $ops->medianResolutionMinutes($since),
                'slaCompliance' => $ops->slaCompliance($since),
            ],
        };

        return view('livewire.analytics.dashboards', [...$data, 'activeTab' => $tab, 'activeDays' => $days])
            ->title(__('dashboard.title'));
    }

    /**
     * Today's spend against the configured daily budget, or null when it is
     * within it (FR-6.2).
     *
     * @return array{spend: float, threshold: float}|null
     */
    private function alarm(CostMetrics $cost): ?array
    {
        $threshold = app(Settings::class)->dailyCostAlarmEur();
        $spend = $cost->totalCost(now()->startOfDay());

        return $spend > $threshold ? ['spend' => $spend, 'threshold' => $threshold] : null;
    }
}
