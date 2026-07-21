<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $filename = fake()->word().'.png';

        return [
            'message_id' => Message::factory(),
            'filename' => $filename,
            'mime' => 'image/png',
            'size_bytes' => fake()->numberBetween(1_000, 10_000_000),
            'path' => 'attachments/'.fake()->uuid().'/'.$filename,
        ];
    }
}
