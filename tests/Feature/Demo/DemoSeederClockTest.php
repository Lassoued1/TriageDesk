<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\AiCall;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

/*
|--------------------------------------------------------------------------
| Nothing in the demo happens in the future (§7.2)
|--------------------------------------------------------------------------
|
| Found by looking at the running demo, not by a failing test: a ticket showed
| "5 hours from now" on its thread. The generator spreads tickets across office
| hours, and on the current day those hours have not necessarily arrived — so
| the last few tickets, their replies and their resolutions all landed ahead of
| the clock, which also let a ticket be answered before it existed.
|
| Seeding at 04:00 is the case that produced it: the whole 08:00–16:00 band is
| still ahead.
|
*/

uses(RefreshDatabase::class);

it('never seeds a ticket, message or reply into the future (§7.2)', function () {
    // Early morning: every office hour of the current day is still to come.
    Carbon::setTestNow(Carbon::parse('2026-08-10 04:12:00'));

    $this->seed(DemoSeeder::class);

    $now = now();

    expect(Ticket::where('created_at', '>', $now)->count())->toBe(0)
        ->and(Ticket::where('first_response_at', '>', $now)->count())->toBe(0)
        ->and(Ticket::where('resolved_at', '>', $now)->count())->toBe(0)
        ->and(Ticket::where('closed_at', '>', $now)->count())->toBe(0)
        ->and(Message::where('created_at', '>', $now)->count())->toBe(0)
        ->and(ReplyDraft::where('created_at', '>', $now)->count())->toBe(0)
        ->and(AiCall::where('created_at', '>', $now)->count())->toBe(0)
        ->and(ActivityLog::where('created_at', '>', $now)->count())->toBe(0);

    Carbon::setTestNow();
})->group('slow');

it('never answers a ticket before it arrived (§7.2)', function () {
    Carbon::setTestNow(Carbon::parse('2026-08-10 04:12:00'));

    $this->seed(DemoSeeder::class);

    // The clamp must not create the opposite absurdity by pinning a reply to
    // "now" while its ticket stays in the morning.
    $backwards = Ticket::query()
        ->whereNotNull('first_response_at')
        ->whereColumn('first_response_at', '<', 'created_at')
        ->count();

    expect($backwards)->toBe(0);

    Carbon::setTestNow();
})->group('slow');

it('still fills the whole window when seeded late in the day (§7.2)', function () {
    Carbon::setTestNow(Carbon::parse('2026-08-10 23:30:00'));

    $this->seed(DemoSeeder::class);

    // The clamp must not quietly shrink the dataset the dashboards depend on.
    expect(Ticket::query()->count())->toBe(121)
        ->and(Ticket::whereNotNull('first_response_at')->count())->toBeGreaterThan(90);

    Carbon::setTestNow();
})->group('slow');
