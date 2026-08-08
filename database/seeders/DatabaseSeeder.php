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
        // Enough to sign in and walk the Sprint 3 drafting demo (§8). Sprint 4
        // replaces this with the full ~120-ticket dataset behind `demo:reset`.
        $this->call(DraftingDemoSeeder::class);
    }
}
