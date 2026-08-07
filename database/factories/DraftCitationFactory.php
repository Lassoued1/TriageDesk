<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Article;
use App\Models\DraftCitation;
use App\Models\ReplyDraft;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DraftCitation>
 */
class DraftCitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // The snapshot mirrors the article it is taken from, so both are built
        // from the same title rather than read back after insertion.
        $title = rtrim(fake()->sentence(4), '.');

        return [
            'reply_draft_id' => ReplyDraft::factory(),
            'article_id' => Article::factory()->state(['title' => $title]),
            'article_title' => $title,
            'rank' => 1,
            'score' => fake()->randomFloat(5, 0.3, 0.9),
        ];
    }
}
