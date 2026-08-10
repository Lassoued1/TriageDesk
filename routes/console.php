<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The demo restores itself overnight (FR-6.4, §7.2), so whatever a visitor did
// to it during the day is gone by morning. Registered only when the flag is on:
// a scheduled truncate should not be one config edit away on a real deployment.
if (Config::boolean('triagedesk.demo_mode')) {
    Schedule::command('demo:reset')->dailyAt('03:00')->withoutOverlapping();
}

// Retention (NFR-4). Scheduled unconditionally: the window is a promise made on
// the privacy page, and a promise that only holds when someone remembers to run
// a command is not one. Runs before the demo reset so the two never overlap.
Schedule::command('tickets:purge')->dailyAt('02:30')->withoutOverlapping();

// Spend alarm (FR-6.2, DEPLOYMENT §7). Hourly against the day's budget, not
// nightly: a runaway loop found tomorrow has already spent what it was going
// to spend.
Schedule::command('ai:cost-alarm')->hourly()->withoutOverlapping();
