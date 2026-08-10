<?php

declare(strict_types=1);

use App\Livewire\Analytics\Dashboards;
use App\Models\AiCall;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Daily AI-spend alarm (FR-6.2, DEPLOYMENT §7)
|--------------------------------------------------------------------------
|
| The threshold has been configurable since S8 and nothing read it. These are
| the two places it now has an effect: the log, which is the alerting channel,
| and the screen where the money is being read about.
|
*/

uses(RefreshDatabase::class);

it('stays quiet inside the budget (FR-6.2)', function () {
    Config::set('ai.daily_cost_alarm_eur', 1.0);
    AiCall::factory()->create(['cost_eur' => 0.2, 'created_at' => now()]);

    Log::spy();

    expect(Artisan::call('ai:cost-alarm'))->toBe(0);

    Log::shouldNotHaveReceived('warning');
});

it('logs a structured event once the day is over budget (FR-6.2, §7)', function () {
    Config::set('ai.daily_cost_alarm_eur', 1.0);
    AiCall::factory()->create(['cost_eur' => 1.5, 'created_at' => now()]);

    Log::spy();

    Artisan::call('ai:cost-alarm');

    // The JSON fields are what a log search filters on; the sentence is not.
    Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
        return $context['event'] === 'ai_cost_alarm'
            && $context['spend_eur'] === 1.5
            && $context['threshold_eur'] === 1.0;
    });
});

it('measures the day, not the window on screen (FR-6.2)', function () {
    Config::set('ai.daily_cost_alarm_eur', 1.0);
    // Yesterday's spend blew the budget; today's has not.
    AiCall::factory()->create(['cost_eur' => 9.0, 'created_at' => now()->subDay()]);
    AiCall::factory()->create(['cost_eur' => 0.1, 'created_at' => now()]);

    Log::spy();

    Artisan::call('ai:cost-alarm');

    Log::shouldNotHaveReceived('warning');
});

it('honours a threshold retuned at runtime (FR-6.2, TC-ADM-01)', function () {
    Config::set('ai.daily_cost_alarm_eur', 10.0);
    AiCall::factory()->create(['cost_eur' => 2.0, 'created_at' => now()]);

    app(Settings::class)->set(Settings::DAILY_COST_ALARM_EUR, 1.0);

    Log::spy();

    Artisan::call('ai:cost-alarm');

    Log::shouldHaveReceived('warning');
});

it('shows the alarm on the cost dashboard (FR-6.2, §7)', function () {
    Config::set('ai.daily_cost_alarm_eur', 1.0);
    AiCall::factory()->create(['cost_eur' => 2.5, 'created_at' => now()]);

    Livewire::actingAs(User::factory()->create())
        ->test(Dashboards::class, ['tab' => 'cost'])
        // Surfaced where the money is being read about, not only in a log
        // nobody opens on a good day.
        ->assertSee(__('dashboard.cost.alarm', ['spend' => '2.5000', 'threshold' => '1.00']));
});

it('leaves the cost dashboard clean inside the budget (FR-6.2)', function () {
    Config::set('ai.daily_cost_alarm_eur', 5.0);
    AiCall::factory()->create(['cost_eur' => 0.1, 'created_at' => now()]);

    Livewire::actingAs(User::factory()->create())
        ->test(Dashboards::class, ['tab' => 'cost'])
        ->assertDontSee(__('dashboard.cost.alarm', ['spend' => '0.1000', 'threshold' => '5.00']));
});
