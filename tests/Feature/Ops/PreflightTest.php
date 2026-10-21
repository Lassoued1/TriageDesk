<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Category;
use App\Models\SlaPolicy;
use App\Models\User;
use App\Support\Ops\Check;
use App\Support\Ops\Preflight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| Go-live preflight (DEPLOYMENT §8.1)
|--------------------------------------------------------------------------
|
| The checks are only worth having if they actually fail on a broken
| deployment, so each test breaks one thing and asserts the tool notices.
|
*/

uses(RefreshDatabase::class);

/**
 * @return array<string, Check>
 */
function checks(): array
{
    $byName = [];

    foreach (app(Preflight::class)->run() as $check) {
        $byName[$check->name] = $check;
    }

    return $byName;
}

function healthyDeployment(): void
{
    Config::set('app.debug', false);
    Config::set('app.url', 'https://triagedesk.example');
    Config::set('mail.default', 'smtp');
    Config::set('services.anthropic.key', 'sk-ant-test');
    Config::set('services.inbound_mail.secret', 'whsec');
    Config::set('triagedesk.demo_mode', false);
    Config::set('triagedesk.retention_days', 365);

    Category::factory()->create(['active' => true]);
    Article::factory()->create(['published' => true]);
    SlaPolicy::factory()->create();
}

it('passes on a deployment that is fit to serve (DEPLOYMENT §8.1)', function () {
    healthyDeployment();

    expect(Artisan::call('triagedesk:preflight'))->toBe(0);
});

it('fails when debug mode is on (§8.1)', function () {
    healthyDeployment();
    Config::set('app.debug', true);

    // Stack traces and environment values, served to whoever hits an error.
    expect(checks()['APP_DEBUG']->failed())->toBeTrue()
        ->and(Artisan::call('triagedesk:preflight'))->toBe(1);
});

it('fails when a migration is pending even though others have run (§8.1)', function () {
    healthyDeployment();
    $migration = DB::table('migrations')->orderByDesc('id')->value('migration');
    DB::table('migrations')->where('migration', $migration)->delete();

    expect(checks()['Migrations']->failed())->toBeTrue()
        ->and(checks()['Migrations']->detail)->toContain('1 pending')
        ->and(Artisan::call('triagedesk:preflight'))->toBe(1);
});

it('fails when replies could never be delivered (§8.1)', function () {
    healthyDeployment();
    Config::set('mail.default', 'log');

    // An approved reply that goes to a log file is worse than an error: the
    // agent believes the customer was answered.
    expect(checks()['Mail transport']->failed())->toBeTrue();
});

it('fails without an Anthropic key, and does not spend one to find out (§8.1)', function () {
    healthyDeployment();

    // Present: the check says so and points at the command that actually costs
    // money, rather than calling the API from a checklist.
    expect(checks()['Anthropic key']->detail)->toContain('ai:ping');

    Config::set('services.anthropic.key', null);

    expect(checks()['Anthropic key']->failed())->toBeTrue();
});

it('fails when triage has nothing to classify into (§8.1)', function () {
    healthyDeployment();
    Category::query()->update(['active' => false]);

    expect(checks()['Categories']->failed())->toBeTrue();
});

it('warns about the data gaps that boot perfectly and are broken (§8.1)', function () {
    healthyDeployment();
    SlaPolicy::query()->delete();
    Article::query()->update(['published' => false]);

    // Neither stops the app from starting: no ticket gets a deadline, and every
    // draft comes back ungrounded.
    expect(checks()['SLA policies']->status)->toBe('warn')
        ->and(checks()['Help centre']->status)->toBe('warn')
        ->and(Artisan::call('triagedesk:preflight'))->toBe(0)
        ->and(Artisan::call('triagedesk:preflight', ['--strict' => true]))->toBe(1);
});

it('fails when demo mode is on with no guest to sign in as (FR-6.4)', function () {
    healthyDeployment();
    Config::set('triagedesk.demo_mode', true);

    expect(checks()['Demo mode']->failed())->toBeTrue();

    User::factory()->create(['role' => UserRole::Guest]);

    // With the account present it drops to a warning: demo mode is a real
    // choice, but one worth reading twice on a production checklist.
    expect(checks()['Demo mode']->status)->toBe('warn');
});

it('refuses a retention window that would purge everything (NFR-4)', function () {
    healthyDeployment();
    Config::set('triagedesk.retention_days', 0);

    expect(checks()['Retention']->failed())->toBeTrue();
});

it('names the human checks it cannot make (§8.1)', function () {
    healthyDeployment();

    Artisan::call('triagedesk:preflight');

    // A green tool that stays quiet about DNS, the firewall and the restore
    // drill reads as a full go-live sign-off, which it is not.
    expect(Artisan::output())->toContain('restore drill');
});
