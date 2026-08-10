<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The daily AI-spend alarm (FR-6.2, §4.6, DEPLOYMENT §7).
 *
 * Runs hourly against the spend since midnight, not once at the end of the day:
 * a runaway retry loop that is discovered tomorrow has already cost whatever it
 * was going to cost. The threshold is a day's budget; this asks every hour
 * whether the day has already spent it.
 *
 * It keeps warning while the day stays over budget, and that is intended — the
 * condition is still true, and a one-shot alarm is one someone can miss.
 */
final class CostAlarm extends Command
{
    protected $signature = 'ai:cost-alarm';

    protected $description = 'Warn when today’s AI spend has passed the configured daily threshold (FR-6.2).';

    public function handle(Settings $settings): int
    {
        $threshold = $settings->dailyCostAlarmEur();
        $spend = round((float) DB::table('ai_calls')
            ->where('created_at', '>=', now()->startOfDay())
            ->sum('cost_eur'), 5);

        if ($spend <= $threshold) {
            $this->components->info(sprintf('AI spend today: €%.5f of €%.2f.', $spend, $threshold));

            return self::SUCCESS;
        }

        // Structured, because the log is the alerting channel (§7): the JSON
        // fields are what a log search filters on, not the sentence.
        Log::warning('Daily AI cost alarm tripped.', [
            'event' => 'ai_cost_alarm',
            'spend_eur' => $spend,
            'threshold_eur' => $threshold,
            'date' => now()->toDateString(),
        ]);

        $this->components->warn(sprintf('AI spend today is €%.5f, over the €%.2f alarm.', $spend, $threshold));

        return self::SUCCESS;
    }
}
