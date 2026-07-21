<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MessageKind;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * A customer message (author_id null = customer, §6.4).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'kind' => MessageKind::Customer,
            'author_id' => null,
            'from_email' => fake()->safeEmail(),
            'body_text' => fake()->paragraph(),
            'body_html' => null,
            'message_id_header' => '<'.fake()->uuid().'@example.com>',
            'in_reply_to' => null,
        ];
    }

    public function agentReply(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => MessageKind::AgentReply,
            'author_id' => User::factory(),
            'from_email' => null,
            'message_id_header' => '<'.fake()->uuid().'@triagedesk.test>',
        ]);
    }

    public function internalNote(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => MessageKind::InternalNote,
            'author_id' => User::factory(),
            'from_email' => null,
            'message_id_header' => null,
        ]);
    }
}
