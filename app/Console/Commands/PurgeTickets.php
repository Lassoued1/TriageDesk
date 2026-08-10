<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Gdpr\RetentionPurge;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;

/**
 * Enforces the retention window (NFR-4). Scheduled nightly; the number it
 * enforces is the one published on the privacy page.
 */
final class PurgeTickets extends Command
{
    protected $signature = 'tickets:purge
        {--days= : Override the configured retention window}
        {--dry-run : Report what would go without deleting anything}';

    protected $description = 'Delete tickets past the retention window, attachments included (NFR-4).';

    public function handle(RetentionPurge $purge): int
    {
        $days = $this->days();

        if ($days < 1) {
            $this->components->error('Retention must be at least one day; refusing to purge everything.');

            return self::FAILURE;
        }

        $before = now()->subDays($days)->startOfDay();

        if ($this->option('dry-run')) {
            $this->components->info(sprintf(
                'Dry run: tickets opened before %s would be deleted. Run without --dry-run to do it.',
                $before->toDateString(),
            ));

            return self::SUCCESS;
        }

        $result = $purge->purge($before);

        $this->components->info(sprintf(
            'Purged %d ticket(s) opened before %s, and %d attached file(s).',
            $result['tickets'],
            $before->toDateString(),
            $result['files'],
        ));

        // Said out loud rather than buried: a retention window that keeps
        // catching live conversations is set too short for how the desk works.
        if ($result['open'] > 0) {
            $this->components->warn(sprintf(
                '%d of them had not been closed. Retention applies regardless — check the window is right.',
                $result['open'],
            ));
        }

        return self::SUCCESS;
    }

    private function days(): int
    {
        $override = $this->option('days');

        return is_numeric($override)
            ? (int) $override
            : Config::integer('triagedesk.retention_days');
    }
}
