<?php

declare(strict_types=1);

use App\Models\Ticket;
use App\Support\Metrics\MetricWindow;
use App\Support\Metrics\OpsMetrics;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| The seeder entry point preserves model events (FR-3.3, FR-5.1)
|--------------------------------------------------------------------------
|
| DemoSeederTest seeds DemoSeeder directly, which is not how the dataset is
| ever actually produced: `migrate:fresh --seed` and `db:seed` both enter
| through DatabaseSeeder. That gap hid a real defect — Laravel's scaffold trait
| `WithoutModelEvents` on DatabaseSeeder silenced TicketObserver, so every
| seeded ticket was left with a null `sla_due_at` and the Ops dashboard's
| SLA-compliance tile rendered "—" on the demo a reviewer opens first.
|
| The sibling assertion in DemoSeederTest cannot catch it: slaCompliance()
| returns null when nothing is settled, and `expect(null)->toBeLessThan(100.0)`
| passes. So this file seeds through the entry point on purpose, and asserts on
| null rather than on a bound. It is the only test that covers that path.
|
| One test rather than two, for the reason DemoSeederTest gives: seeding 121
| tickets through the real model events costs about ten seconds, and that price
| is paid per test, not per assertion.
|
*/

uses(RefreshDatabase::class);

it('computes SLA deadlines and a reportable compliance figure (FR-3.3, FR-5.1)', function () {
    $this->seed(DatabaseSeeder::class);

    $priced = Ticket::query()->whereNotNull('priority');

    expect($priced->clone()->count())->toBeGreaterThan(100)
        // A priority is all SlaClock needs, and the seeded policies cover all
        // four — so every triaged ticket must carry a deadline.
        ->and($priced->clone()->whereNull('sla_due_at')->count())->toBe(0)
        // null is precisely what the dashboard renders as "—".
        ->and(app(OpsMetrics::class)->slaCompliance(MetricWindow::since(30)))
        ->not->toBeNull();
});
