<?php

declare(strict_types=1);

use App\Enums\AiCallPurpose;
use App\Enums\TicketStatus;
use App\Enums\TriageOutcome;
use App\Enums\UserRole;
use App\Models\AiCall;
use App\Models\Article;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\TriageResult;
use App\Models\User;
use App\Support\Metrics\AiMetrics;
use App\Support\Metrics\CostMetrics;
use App\Support\Metrics\MetricWindow;
use App\Support\Metrics\OpsMetrics;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| The demo dataset (§7.2, FR-6.4)
|--------------------------------------------------------------------------
|
| The dataset is a deliverable, not scaffolding: every dashboard a reviewer
| opens in the first five minutes reads from it, so a shape assertion here is
| what stops "the demo looks empty" from being discovered live.
|
| Grouped into four tests rather than a dozen on purpose. Seeding 121 tickets
| through the real model events costs about ten seconds against a containerised
| Postgres, and that price is paid per test, not per assertion.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DemoSeeder::class);
});

it('seeds the volume, mix and accounts the demo spec asks for (§7.2)', function () {
    $tickets = Ticket::query()->get();

    // 120 generated plus the hand-written SEPA walkthrough ticket.
    expect($tickets)->toHaveCount(121)
        ->and($tickets->where('language', 'fr')->count())
        ->toBeGreaterThan($tickets->where('language', 'en')->count())
        ->and(Article::where('published', true)->count())->toBeGreaterThanOrEqual(15)
        ->and(User::where('role', UserRole::Agent)->count())->toBe(3)
        ->and(User::where('role', UserRole::Admin)->count())->toBe(1)
        ->and(User::where('role', UserRole::Guest)->count())->toBe(1)
        // Some tickets are still waiting to be triaged, as they always are
        // (FR-1.5).
        ->and(Ticket::where('status', TicketStatus::New)->count())->toBeGreaterThan(0);
});

it('gives every dashboard something to report (FR-5.1–5.3)', function () {
    $since = MetricWindow::since(30);
    $series = app(OpsMetrics::class)->volumeByDay($since);

    $counts = array_column($series, 'count');

    expect($series)->toHaveCount(30)
        // A dataset bunched onto one day makes every chart in S7 useless.
        ->and(array_filter($series, static fn (array $day): bool => $day['count'] === 0))->toBeEmpty()
        // …and a dead-flat one makes it look like a simulation. Deterministic
        // is not the same as uniform: weekends are quiet and one day carries an
        // incident, reproducibly.
        ->and(max($counts))->toBeGreaterThan(min($counts) + 2)
        ->and(count(array_unique($counts)))->toBeGreaterThan(2)
        ->and(app(OpsMetrics::class)->medianFirstResponseMinutes($since))->not->toBeNull()
        // Some tickets miss their target: a flat 100 % would say nothing.
        ->and(app(OpsMetrics::class)->slaCompliance($since))->toBeLessThan(100.0)
        ->and(app(AiMetrics::class)->acceptanceRate($since))->not->toBeNull()
        ->and(app(AiMetrics::class)->manualTriageRate($since))->toBeGreaterThan(0.0)
        ->and(app(CostMetrics::class)->totalCost($since))->toBeGreaterThan(0.0);
});

it('pre-computes the AI history without faking what the system cannot do (§7.2)', function () {
    expect(AiCall::where('purpose', AiCallPurpose::Triage)->count())->toBeGreaterThan(100)
        ->and(TriageResult::where('outcome', TriageOutcome::Applied)->count())->toBeGreaterThan(80)
        ->and(Ticket::where('needs_manual_triage', true)->count())->toBeGreaterThan(5)
        // Seeding a plausible-looking cache rate would be inventing a
        // capability: our prompts sit below the provider's cacheable minimum
        // (§4.5), so the demo reads 0 % exactly like the running system.
        ->and(AiCall::where('cache_read_tokens', '>', 0)->exists())->toBeFalse()
        ->and(app(CostMetrics::class)->cacheHitRate(MetricWindow::since(30)))->toBe(0.0)
        // Invariant #1 holds in the fixtures too, or the demo would be showing
        // something the app forbids.
        ->and(ReplyDraft::whereNotNull('sent_text')->count())->toBeGreaterThan(0)
        ->and(ReplyDraft::whereNotNull('sent_text')->whereNull('sent_by')->count())->toBe(0);
});

it('produces the same dataset twice (§7.2)', function () {
    $before = Ticket::query()->count();

    $this->seed(DemoSeeder::class);

    // Nightly reseeding is only trustworthy if a second run is a no-op rather
    // than a second helping.
    expect(Ticket::query()->count())->toBe($before)
        ->and(User::where('email', 'nadia@triagedesk.test')->count())->toBe(1)
        ->and(Article::where('slug', 'reset-your-password')->count())->toBe(1);
});
