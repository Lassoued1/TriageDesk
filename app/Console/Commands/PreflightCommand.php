<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Ops\Check;
use App\Support\Ops\Preflight;
use Illuminate\Console\Command;

/**
 * Runs the machine-checkable go-live checks (DEPLOYMENT §8.1) and exits
 * non-zero if the deployment is not fit to serve.
 *
 * Meant for the deploy pipeline as much as for a person: a checklist that only
 * a human runs is a checklist that gets skipped on the deploy that needed it.
 */
final class PreflightCommand extends Command
{
    protected $signature = 'triagedesk:preflight {--strict : Treat warnings as failures too}';

    protected $description = 'Verify the deployment is fit to serve (DEPLOYMENT §8.1).';

    public function handle(Preflight $preflight): int
    {
        $checks = $preflight->run();

        $this->table(
            ['', 'Check', 'Detail'],
            array_map(static fn (Check $check): array => [
                match ($check->status) {
                    'ok' => '<fg=green>PASS</>',
                    'warn' => '<fg=yellow>WARN</>',
                    default => '<fg=red>FAIL</>',
                },
                $check->name,
                $check->detail,
            ], $checks),
        );

        $failed = array_filter($checks, static fn (Check $check): bool => $check->failed());
        $warned = array_filter($checks, static fn (Check $check): bool => $check->status === 'warn');

        if ($failed !== [] || ($this->option('strict') && $warned !== [])) {
            $this->components->error(sprintf(
                '%d check(s) failed and %d warned. This deployment is not ready.',
                count($failed),
                count($warned),
            ));

            return self::FAILURE;
        }

        // Named rather than implied: the tool must not read as a full green
        // light when the items it cannot see are the dangerous ones.
        $this->components->info('Automated checks passed. Still yours to confirm: DNS and TLS, firewall and SSH, '
            .'the backup cron, and the restore drill (DEPLOYMENT §8.1).');

        return self::SUCCESS;
    }
}
