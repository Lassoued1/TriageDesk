<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TriageOutcome;
use App\Models\AiCall;
use App\Models\Ticket;
use App\Models\TriageResult;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TriageResult>
 */
class TriageResultFactory extends Factory
{
    /**
     * An applied triage run (§6.4).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $confidences = [
            'category' => fake()->randomFloat(3, 0.75, 0.99),
            'priority' => fake()->randomFloat(3, 0.75, 0.99),
            'sentiment' => fake()->randomFloat(3, 0.75, 0.99),
            'language' => fake()->randomFloat(3, 0.75, 0.99),
        ];

        return [
            'ticket_id' => Ticket::factory(),
            'ai_call_id' => AiCall::factory(),
            'category_value' => 'billing',
            'category_confidence' => $confidences['category'],
            'priority_value' => 'P2',
            'priority_confidence' => $confidences['priority'],
            'sentiment_value' => 'negative',
            'sentiment_confidence' => $confidences['sentiment'],
            'language_value' => 'en',
            'language_confidence' => $confidences['language'],
            'summary' => fake()->sentence(),
            'min_confidence' => min($confidences),
            'outcome' => TriageOutcome::Applied,
        ];
    }

    /**
     * A run that produced no labels — every non-applied outcome (FR-2.2/2.3).
     */
    public function withoutLabels(TriageOutcome $outcome = TriageOutcome::Failed): static
    {
        return $this->state(fn (array $attributes) => [
            'outcome' => $outcome,
            'category_value' => null,
            'category_confidence' => null,
            'priority_value' => null,
            'priority_confidence' => null,
            'sentiment_value' => null,
            'sentiment_confidence' => null,
            'language_value' => null,
            'language_confidence' => null,
            'summary' => null,
            'min_confidence' => null,
        ]);
    }
}
