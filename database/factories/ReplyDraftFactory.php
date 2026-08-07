<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReplyDraft>
 */
class ReplyDraftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'draft_text' => fake()->paragraph(),
            'grounded' => true,
        ];
    }

    public function ungrounded(): static
    {
        return $this->state(fn (): array => ['grounded' => false]);
    }

    /**
     * A sent draft always carries its approver — the database refuses anything
     * else (invariant #1), so the factory cannot model an unapproved send.
     */
    public function sent(?User $approver = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'sent_text' => $attributes['draft_text'] ?? fake()->paragraph(),
            'sent_by' => $approver->id ?? User::factory(),
            'similarity' => 1.0,
        ]);
    }
}
