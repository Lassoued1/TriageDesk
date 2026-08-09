<?php

declare(strict_types=1);

use App\Enums\AiCallPurpose;
use App\Enums\AiCallStatus;
use App\Enums\TicketPriority;
use App\Enums\TriageOutcome;
use App\Livewire\Analytics\Dashboards;
use App\Models\AiCall;
use App\Models\Category;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\TriageResult;
use App\Models\User;
use App\Support\Metrics\AiMetrics;
use App\Support\Metrics\CostMetrics;
use App\Support\Metrics\OpsMetrics;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| TC-ANA-01 / 02 / 03 — the S7 dashboards (FR-5.1–5.3)
|--------------------------------------------------------------------------
|
| Each figure is asserted against a fixture whose answer is known by hand, so
| a wrong aggregate fails here rather than being quietly believed on screen.
|
*/

uses(RefreshDatabase::class);

function since(int $days = 30): CarbonInterface
{
    return now()->subDays($days - 1)->startOfDay();
}

// ------------------------------------------------------------------ ops

it('computes volumes, medians and SLA compliance (TC-ANA-01, FR-5.1)', function () {
    $billing = Category::factory()->create(['name' => 'Billing']);

    // Two answered inside a 60-minute target.
    foreach ([10, 30] as $minutes) {
        Ticket::factory()->create([
            'category_id' => $billing->id,
            'priority' => TicketPriority::P1,
            'created_at' => now()->subDays(2),
            'first_response_at' => now()->subDays(2)->addMinutes($minutes),
            'sla_due_at' => now()->subDays(2)->addHour(),
        ]);
    }

    // Answered late: counts against compliance.
    Ticket::factory()->create([
        'category_id' => $billing->id,
        'priority' => TicketPriority::P2,
        'created_at' => now()->subDays(3),
        'first_response_at' => now()->subDays(3)->addHours(5),
        'sla_due_at' => now()->subDays(3)->addHour(),
    ]);

    // Still running inside its window: settled neither way, so excluded.
    Ticket::factory()->create([
        'priority' => TicketPriority::P3,
        'created_at' => now()->subMinutes(5),
        'first_response_at' => null,
        'sla_due_at' => now()->addHours(8),
    ]);

    $ops = app(OpsMetrics::class);

    // Answered in 10, 30 and 300 minutes. The mean would be 113 — one late
    // ticket making a healthy queue look broken, which is exactly why FR-5.1
    // asks for a median.
    expect($ops->medianFirstResponseMinutes(since()))->toBe(30.0)
        // 2 met of 3 settled — the running one does not dilute it.
        ->and($ops->slaCompliance(since()))->toBe(66.7)
        ->and(collect($ops->volumeByCategory(since()))->firstWhere('label', 'Billing')['count'])->toBe(3);
});

it('zero-fills quiet days so the axis stays honest (FR-5.1)', function () {
    Ticket::factory()->create(['created_at' => now()->subDays(2)]);

    $series = app(OpsMetrics::class)->volumeByDay(since(7));

    expect($series)->toHaveCount(7)
        ->and(collect($series)->sum('count'))->toBe(1)
        ->and(collect($series)->firstWhere('date', now()->subDays(2)->format('Y-m-d'))['count'])->toBe(1)
        ->and(collect($series)->firstWhere('date', now()->format('Y-m-d'))['count'])->toBe(0);
});

it('reports no median rather than zero when nothing was answered (FR-5.1)', function () {
    Ticket::factory()->create(['created_at' => now()->subDay(), 'first_response_at' => null]);

    // Null and zero are different statements; zero would read as "instant".
    expect(app(OpsMetrics::class)->medianFirstResponseMinutes(since()))->toBeNull()
        ->and(app(OpsMetrics::class)->slaCompliance(since()))->toBeNull();
});

it('ignores tickets outside the window (FR-5.1)', function () {
    Ticket::factory()->create(['created_at' => now()->subDays(60)]);

    expect(collect(app(OpsMetrics::class)->volumeByDay(since(30)))->sum('count'))->toBe(0);
});

// ------------------------------------------------------------------- ai

it('computes acceptance and manual-triage rates (TC-ANA-02, FR-5.2)', function () {
    // Three sent replies, one of them edited → 66.7 % accepted.
    ReplyDraft::factory()->count(2)->create(['sent_text' => 'as drafted', 'sent_by' => User::factory(), 'similarity' => 0.99]);
    ReplyDraft::factory()->create(['sent_text' => 'rewritten', 'sent_by' => User::factory(), 'similarity' => 0.42]);
    // Never sent: not part of the acceptance denominator.
    ReplyDraft::factory()->create();

    TriageResult::factory()->count(3)->create(['outcome' => TriageOutcome::Applied]);
    TriageResult::factory()->create(['outcome' => TriageOutcome::LowConfidence]);

    $ai = app(AiMetrics::class);

    expect($ai->acceptanceRate(since()))->toBe(66.7)
        ->and($ai->manualTriageRate(since()))->toBe(25.0);
});

it('buckets triage confidence the way the golden report does (FR-5.2)', function () {
    foreach ([0.42, 0.75, 0.88, 0.96, 0.99] as $confidence) {
        TriageResult::factory()->create(['min_confidence' => $confidence]);
    }

    $counts = collect(app(AiMetrics::class)->confidenceDistribution(since()))->pluck('count', 'label');

    expect($counts['0.00–0.70'])->toBe(1)
        ->and($counts['0.70–0.80'])->toBe(1)
        ->and($counts['0.80–0.90'])->toBe(1)
        // 1.00 is inclusive at the top: a perfectly confident run must land
        // somewhere rather than vanishing from the distribution.
        ->and($counts['0.90–1.00'])->toBe(2);
});

it('reports no acceptance rate before anything is sent (FR-5.2)', function () {
    ReplyDraft::factory()->create();

    expect(app(AiMetrics::class)->acceptanceRate(since()))->toBeNull();
});

// ----------------------------------------------------------------- cost

it('aggregates euros, tokens and cache hits (TC-ANA-03, FR-5.3)', function () {
    AiCall::factory()->create([
        'created_at' => now()->subDay(),
        'cost_eur' => 0.01,
        'input_tokens' => 300,
        'output_tokens' => 100,
        'cache_read_tokens' => 700,
        'purpose' => AiCallPurpose::Triage,
        'status' => AiCallStatus::Ok,
    ]);
    AiCall::factory()->create([
        'created_at' => now()->subDay(),
        'cost_eur' => 0.02,
        'input_tokens' => 0,
        'output_tokens' => 50,
        'cache_read_tokens' => 0,
        'purpose' => AiCallPurpose::Draft,
        'status' => AiCallStatus::Ok,
    ]);
    Ticket::factory()->count(3)->create(['created_at' => now()->subDay()]);

    $cost = app(CostMetrics::class);
    $yesterday = collect($cost->perDay(since()))->firstWhere('date', now()->subDay()->format('Y-m-d'));

    expect($cost->totalCost(since()))->toBe(0.03)
        ->and($cost->averageCostPerTicket(since()))->toBe(0.01)
        // 700 cached of 1000 prompt tokens.
        ->and($cost->cacheHitRate(since()))->toBe(70.0)
        ->and($yesterday['tokens'])->toBe(1150)
        ->and($yesterday['cost'])->toBe(0.03);
});

it('reports a true 0 % cache rate rather than nothing (FR-5.3)', function () {
    // Today's reality: the prompt prefix is below the provider's cacheable
    // minimum, so the breakpoint is ignored and no tokens are ever served from
    // cache. The metric must say 0 %, which is accurate — not null, which
    // would read as "unmeasured".
    AiCall::factory()->create(['input_tokens' => 500, 'cache_read_tokens' => 0]);

    expect(app(CostMetrics::class)->cacheHitRate(since()))->toBe(0.0);
});

it('reports no spend per ticket when no ticket was opened (FR-5.3)', function () {
    AiCall::factory()->create(['cost_eur' => 0.05]);

    expect(app(CostMetrics::class)->averageCostPerTicket(since()))->toBeNull();
});

// ------------------------------------------------------------------ screen

it('renders the three tabs (S7)', function () {
    $agent = User::factory()->create();

    Livewire::actingAs($agent)->test(Dashboards::class)
        ->assertSee(__('dashboard.ops.sla_compliance'))
        ->set('tab', 'ai')
        ->assertSee(__('dashboard.ai.acceptance_rate'))
        ->set('tab', 'cost')
        ->assertSee(__('dashboard.cost.cache_hit'))
        // The 0 % explanation ships with the number, so nobody reads it as a bug.
        ->assertSee(__('dashboard.cost.cache_help'));
});

it('falls back to the ops tab for an unknown tab (S7)', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(Dashboards::class, ['tab' => 'nonsense'])
        ->assertSee(__('dashboard.ops.median_frt'));
});

it('lets a guest read the dashboards (§6.7)', function () {
    $this->actingAs(User::factory()->guest()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(__('dashboard.title'));
});
