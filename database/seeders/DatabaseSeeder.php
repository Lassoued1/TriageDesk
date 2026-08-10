<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // The full §7.2 demo dataset, which itself calls DraftingDemoSeeder for
        // the accounts and the Sprint 3 walkthrough ticket (FR-6.4).
        $this->call(DemoSeeder::class);
    }
}
