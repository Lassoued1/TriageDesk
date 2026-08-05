<?php

declare(strict_types=1);

namespace App\Support;

use App\Ai\TriagePayload;

/**
 * Accumulates golden-run results (TEST_PLAN §6): per-field accuracy, macro
 * accuracy, confidence calibration buckets and the ambiguity check.
 *
 * Pure accounting — no API, no I/O — so the maths is unit-testable without
 * spending a token.
 */
final class GoldenScore
{
    /** The four classified fields scored against the golden labels. */
    public const FIELDS = ['category', 'priority', 'sentiment', 'language'];

    /** Advisory floors (TEST_PLAN §6); breaching one warns, never blocks. */
    public const CATEGORY_FLOOR = 0.85;

    public const PRIORITY_FLOOR = 0.75;

    /** @var array<string, int> */
    private array $correct = ['category' => 0, 'priority' => 0, 'sentiment' => 0, 'language' => 0];

    private int $scored = 0;

    /** @var list<array{id: string, error: string, message: string}> */
    private array $failures = [];

    /** @var list<array{id: string, field: string, expected: string, actual: string, confidence: float}> */
    private array $misses = [];

    /**
     * Calibration: predictions bucketed by confidence, with how many were right.
     *
     * @var array<string, array{total: int, correct: int}>
     */
    private array $buckets = [
        '0.00–0.70' => ['total' => 0, 'correct' => 0],
        '0.70–0.80' => ['total' => 0, 'correct' => 0],
        '0.80–0.90' => ['total' => 0, 'correct' => 0],
        '0.90–1.00' => ['total' => 0, 'correct' => 0],
    ];

    private int $ambiguousTotal = 0;

    private int $ambiguousUncertain = 0;

    private float $costEur = 0.0;

    public function __construct(private readonly float $threshold) {}

    /**
     * @param  array{id: string, expected: array<string, string>, ambiguous: bool}  $item
     */
    public function record(array $item, TriagePayload $payload): void
    {
        $this->scored++;

        $predictions = [
            'category' => [$payload->category, $payload->categoryConfidence],
            'priority' => [$payload->priority->value, $payload->priorityConfidence],
            'sentiment' => [$payload->sentiment->value, $payload->sentimentConfidence],
            'language' => [$payload->language, $payload->languageConfidence],
        ];

        foreach ($predictions as $field => [$actual, $confidence]) {
            $expected = $item['expected'][$field] ?? '';
            $hit = $actual === $expected;

            if ($hit) {
                $this->correct[$field]++;
            } else {
                $this->misses[] = [
                    'id' => $item['id'],
                    'field' => $field,
                    'expected' => $expected,
                    'actual' => $actual,
                    'confidence' => $confidence,
                ];
            }

            $bucket = $this->bucketFor($confidence);
            $this->buckets[$bucket] = [
                'total' => $this->buckets[$bucket]['total'] + 1,
                'correct' => $this->buckets[$bucket]['correct'] + ($hit ? 1 : 0),
            ];
        }

        // Calibration check: a deliberately vague ticket should come back with a
        // confidence low enough to route it to a human (TEST_PLAN §6).
        if ($item['ambiguous']) {
            $this->ambiguousTotal++;

            if ($payload->minConfidence() < $this->threshold) {
                $this->ambiguousUncertain++;
            }
        }
    }

    /**
     * @param  array{id: string}  $item
     */
    public function recordFailure(array $item, string $error, string $message = ''): void
    {
        $this->failures[] = ['id' => $item['id'], 'error' => $error, 'message' => $message];
    }

    public function addCost(float $eur): void
    {
        $this->costEur += $eur;
    }

    public function accuracy(string $field): float
    {
        return $this->scored === 0 ? 0.0 : $this->correct[$field] / $this->scored;
    }

    /**
     * Mean of the four per-field accuracies.
     */
    public function macroAccuracy(): float
    {
        $sum = 0.0;

        foreach (self::FIELDS as $field) {
            $sum += $this->accuracy($field);
        }

        return $sum / count(self::FIELDS);
    }

    /**
     * Advisory warnings, empty when everything is within its floor.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        $warnings = [];

        if ($this->accuracy('category') < self::CATEGORY_FLOOR) {
            $warnings[] = sprintf(
                'Category accuracy %.1f%% is below the %.0f%% floor.',
                $this->accuracy('category') * 100,
                self::CATEGORY_FLOOR * 100,
            );
        }

        if ($this->accuracy('priority') < self::PRIORITY_FLOOR) {
            $warnings[] = sprintf(
                'Priority accuracy %.1f%% is below the %.0f%% floor.',
                $this->accuracy('priority') * 100,
                self::PRIORITY_FLOOR * 100,
            );
        }

        if ($this->ambiguousTotal > 0 && $this->ambiguousUncertain < $this->ambiguousTotal) {
            $warnings[] = sprintf(
                'Calibration: %d of %d ambiguous items came back over-confident (min confidence >= %.2f).',
                $this->ambiguousTotal - $this->ambiguousUncertain,
                $this->ambiguousTotal,
                $this->threshold,
            );
        }

        if ($this->failures !== []) {
            $warnings[] = sprintf('%d item(s) failed outright — see the failures table.', count($this->failures));
        }

        return $warnings;
    }

    public function summaryLine(): string
    {
        return sprintf(
            'Macro accuracy %.1f%% · category %.1f%% · priority %.1f%% · %d scored, %d failed · ~%.4f EUR',
            $this->macroAccuracy() * 100,
            $this->accuracy('category') * 100,
            $this->accuracy('priority') * 100,
            $this->scored,
            count($this->failures),
            $this->costEur,
        );
    }

    public function scored(): int
    {
        return $this->scored;
    }

    /** @return array<string, array{total: int, correct: int}> */
    public function buckets(): array
    {
        return $this->buckets;
    }

    /** @return list<array{id: string, field: string, expected: string, actual: string, confidence: float}> */
    public function misses(): array
    {
        return $this->misses;
    }

    /** @return list<array{id: string, error: string, message: string}> */
    public function failures(): array
    {
        return $this->failures;
    }

    public function costEur(): float
    {
        return $this->costEur;
    }

    /** @return array{total: int, uncertain: int} */
    public function ambiguity(): array
    {
        return ['total' => $this->ambiguousTotal, 'uncertain' => $this->ambiguousUncertain];
    }

    private function bucketFor(float $confidence): string
    {
        return match (true) {
            $confidence < 0.70 => '0.00–0.70',
            $confidence < 0.80 => '0.70–0.80',
            $confidence < 0.90 => '0.80–0.90',
            default => '0.90–1.00',
        };
    }
}
