<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Sentiment;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    /**
     * A freshly ingested ticket: no triage labels yet (FR-1.5 — intake
     * persists before and independently of any AI call).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject' => rtrim(fake()->sentence(6), '.'),
            'status' => TicketStatus::New,
            'requester_name' => fake()->name(),
            'requester_email' => fake()->safeEmail(),
        ];
    }

    /**
     * Triage labels applied (as the pipeline will from Sprint 2 on).
     */
    public function triaged(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TicketStatus::Open,
            'priority' => fake()->randomElement(TicketPriority::cases()),
            'category_id' => Category::factory(),
            'language' => fake()->randomElement(['en', 'fr']),
            'sentiment' => fake()->randomElement(Sentiment::cases()),
            'summary' => fake()->sentence(12),
        ]);
    }

    public function assigned(): static
    {
        return $this->state(fn (array $attributes) => [
            'assignee_id' => User::factory(),
        ]);
    }

    public function needsManualTriage(): static
    {
        return $this->state(fn (array $attributes) => [
            'needs_manual_triage' => true,
        ]);
    }

    public function resolved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => TicketStatus::Resolved,
            'first_response_at' => now()->subHours(2),
            'resolved_at' => now(),
        ]);
    }
}
