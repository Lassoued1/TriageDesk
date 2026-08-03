<?php

declare(strict_types=1);

namespace App\Ai;

use App\Ai\Exceptions\InvalidStructuredOutputException;
use App\Enums\Sentiment;
use App\Enums\TicketPriority;

/**
 * A validated triage classification (§4.3, FR-2.1).
 *
 * The schema is strict, but the application still verifies the shape before
 * trusting it — a model that returns something off-contract must land on the
 * invalid-output branch (FR-2.2), never write half a label onto a ticket.
 */
final readonly class TriagePayload
{
    public function __construct(
        public string $category,
        public float $categoryConfidence,
        public TicketPriority $priority,
        public float $priorityConfidence,
        public Sentiment $sentiment,
        public float $sentimentConfidence,
        public string $language,
        public float $languageConfidence,
        public string $summary,
    ) {}

    /**
     * @param  array<string, mixed>  $data  structured output from the gateway
     * @param  list<string>  $allowedCategories  active category slugs
     *
     * @throws InvalidStructuredOutputException when the payload is off-contract
     */
    public static function fromArray(array $data, array $allowedCategories): self
    {
        [$category, $categoryConfidence] = self::labelled($data, 'category');
        [$priority, $priorityConfidence] = self::labelled($data, 'priority');
        [$sentiment, $sentimentConfidence] = self::labelled($data, 'sentiment');
        [$language, $languageConfidence] = self::labelled($data, 'language');

        if (! in_array($category, $allowedCategories, true)) {
            throw new InvalidStructuredOutputException("Unknown category [{$category}] returned by the model.");
        }

        $priorityCase = TicketPriority::tryFrom($priority);
        $sentimentCase = Sentiment::tryFrom($sentiment);

        if ($priorityCase === null || $sentimentCase === null) {
            throw new InvalidStructuredOutputException('The model returned a priority or sentiment outside the enum.');
        }

        $summary = $data['summary'] ?? null;

        if (! is_string($summary) || trim($summary) === '') {
            throw new InvalidStructuredOutputException('The triage payload carried no summary.');
        }

        return new self(
            category: $category,
            categoryConfidence: $categoryConfidence,
            priority: $priorityCase,
            priorityConfidence: $priorityConfidence,
            sentiment: $sentimentCase,
            sentimentConfidence: $sentimentConfidence,
            language: $language,
            languageConfidence: $languageConfidence,
            summary: trim($summary),
        );
    }

    /**
     * The lowest confidence across all four classified fields — the value the
     * threshold routing compares against (FR-2.3).
     */
    public function minConfidence(): float
    {
        return min(
            $this->categoryConfidence,
            $this->priorityConfidence,
            $this->sentimentConfidence,
            $this->languageConfidence,
        );
    }

    /**
     * Extract a {value, confidence} block.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: float}
     */
    private static function labelled(array $data, string $field): array
    {
        $block = $data[$field] ?? null;

        if (! is_array($block)) {
            throw new InvalidStructuredOutputException("The triage payload is missing the [{$field}] block.");
        }

        $value = $block['value'] ?? null;
        $confidence = $block['confidence'] ?? null;

        if (! is_string($value) || $value === '') {
            throw new InvalidStructuredOutputException("The [{$field}] block carried no value.");
        }

        if (! is_numeric($confidence)) {
            throw new InvalidStructuredOutputException("The [{$field}] block carried no numeric confidence.");
        }

        $confidence = (float) $confidence;

        if ($confidence < 0.0 || $confidence > 1.0) {
            throw new InvalidStructuredOutputException("The [{$field}] confidence is outside 0..1.");
        }

        return [$value, $confidence];
    }
}
