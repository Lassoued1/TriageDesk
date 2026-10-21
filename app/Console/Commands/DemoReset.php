<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\DemoCredentials;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Restores the demo to its seeded state (FR-6.4, §7.2). Scheduled nightly when
 * demo mode is on; safe to run by hand before showing the project to someone.
 *
 * The gate is `triagedesk.demo_mode`, not the environment: the public demo is a
 * production deployment, and what makes wiping it safe is that its data is
 * seeded. On any deployment holding real conversations the flag is off and this
 * command refuses — which is the protection that actually matters, since
 * checking for "production" would have permitted exactly the wrong host.
 */
final class DemoReset extends Command
{
    protected $signature = 'demo:reset {--force : Run even with demo mode off — deletes every row}';

    protected $description = 'Wipe the application data and reseed the public demo dataset.';

    /**
     * Truncated together, so ordering and foreign keys are Postgres's problem
     * rather than a hand-maintained list of dependencies. Sessions go too: after
     * a reset their user rows no longer exist.
     *
     * @var list<string>
     */
    private const TABLES = [
        'draft_citations',
        'reply_drafts',
        'triage_results',
        'ai_calls',
        'attachments',
        'messages',
        'activity_log',
        'tickets',
        'articles',
        'canned_responses',
        'sla_policies',
        'categories',
        'settings',
        'personal_access_tokens',
        'sessions',
        'users',
    ];

    public function handle(): int
    {
        if (! Config::boolean('triagedesk.demo_mode') && ! $this->option('force')) {
            $this->components->error(
                'demo:reset deletes every row and only runs with TRIAGEDESK_DEMO_MODE=true. '
                .'Pass --force if this really is a demo host with the flag unset.'
            );

            return self::FAILURE;
        }

        // Refuse a bad production secret before deleting the existing data.
        DemoCredentials::validate();

        $tables = array_values(array_filter(self::TABLES, static fn (string $table): bool => Schema::hasTable($table)));

        DB::statement('TRUNCATE TABLE '.implode(', ', $tables).' RESTART IDENTITY CASCADE');

        $this->components->info('Demo data cleared; reseeding.');

        $this->callSilent('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

        $this->components->info('Demo reset complete.');

        return self::SUCCESS;
    }
}
