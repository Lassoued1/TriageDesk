<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Article;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = rtrim(fake()->sentence(4), '.');

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
            'body_md' => "## {$title}\n\n".fake()->paragraph()."\n\n- ".fake()->sentence()."\n- ".fake()->sentence(),
            'published' => true,
            'updated_by' => User::factory(),
        ];
    }

    /**
     * An unpublished draft — visible in the editor, invisible to retrieval.
     */
    public function draft(): static
    {
        return $this->state(fn (): array => ['published' => false]);
    }

    public function published(): static
    {
        return $this->state(fn (): array => ['published' => true]);
    }
}
