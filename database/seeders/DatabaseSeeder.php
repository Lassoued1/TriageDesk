<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Deliberately WITHOUT Laravel's scaffold trait `WithoutModelEvents`: that
     * trait silences Eloquent events for everything this seeder calls, and
     * DemoSeeder depends on TicketObserver firing to compute `sla_due_at` from
     * the seeded policy (FR-3.3). With the trait in place every seeded ticket
     * was left with a null deadline, so the Ops dashboard's SLA-compliance tile
     * rendered "—" while `db:seed --class=DemoSeeder` looked fine — the trait is
     * only in the path on the full `migrate:fresh --seed`. Do not re-add it.
     */
    public function run(): void
    {
        // The full §7.2 demo dataset, which itself calls DraftingDemoSeeder for
        // the accounts and the Sprint 3 walkthrough ticket (FR-6.4).
        $this->call(DemoSeeder::class);
    }
}
