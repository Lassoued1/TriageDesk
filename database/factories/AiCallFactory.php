<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiCallPurpose;
use App\Enums\AiCallStatus;
use App\Models\AiCall;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiCall>
 */
class AiCallFactory extends Factory
{
    /**
     * A successful triage call (§6.4).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purpose' => AiCallPurpose::Triage,
            'model' => 'claude-opus-4-8',
            'input_tokens' => fake()->numberBetween(200, 2000),
            'output_tokens' => fake()->numberBetween(50, 500),
            'cache_read_tokens' => fake()->numberBetween(0, 1500),
            'cache_write_tokens' => 0,
            'cost_eur' => fake()->randomFloat(5, 0, 0.05),
            'latency_ms' => fake()->numberBetween(100, 3000),
            'status' => AiCallStatus::Ok,
            'error_code' => null,
        ];
    }

    public function failed(AiCallStatus $status = AiCallStatus::Error, ?string $errorCode = 'error'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'cache_read_tokens' => 0,
            'cache_write_tokens' => 0,
            'cost_eur' => 0,
            'error_code' => $status === AiCallStatus::Error ? $errorCode : null,
        ]);
    }
}
