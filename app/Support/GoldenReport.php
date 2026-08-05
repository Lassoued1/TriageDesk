<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Renders a golden run as Markdown (TEST_PLAN §6): per-field accuracy, macro
 * accuracy, confidence calibration and any advisory warnings. Uploaded as a CI
 * artifact and summarised in the PR, so a prompt change that costs accuracy is
 * visible in review.
 */
final class GoldenReport
{
    public function __construct(
        private readonly GoldenScore $score,
        private readonly string $model,
        private readonly string $promptVersion,
        private readonly float $threshold,
    ) {}

    public function render(): string
    {
        return implode("\n", array_filter([
            '# Golden-set report',
            '',
            $this->metadata(),
            '',
            $this->warningBanner(),
            $this->accuracyTable(),
            '',
            $this->calibrationTable(),
            '',
            $this->ambiguityLine(),
            '',
            $this->missesTable(),
            $this->failuresTable(),
        ], fn (string $block): bool => $block !== ''))."\n";
    }

    private function metadata(): string
    {
        return implode("\n", [
            '| | |',
            '|---|---|',
            '| Run at | '.now()->toDateTimeString().' UTC |',
            '| Model | `'.$this->model.'` |',
            '| Prompt | `'.$this->promptVersion.'` |',
            '| Threshold | '.number_format($this->threshold, 2).' |',
            '| Items scored | '.$this->score->scored().' |',
            '| Approx. cost | €'.number_format($this->score->costEur(), 4).' |',
        ]);
    }

    private function warningBanner(): string
    {
        $warnings = $this->score->warnings();

        if ($warnings === []) {
            return "> ✅ No regression: every advisory threshold met.\n";
        }

        $lines = ['> ⚠️ **Advisory warnings** — review before merging:', '>'];

        foreach ($warnings as $warning) {
            $lines[] = '> - '.$warning;
        }

        return implode("\n", $lines)."\n";
    }

    private function accuracyTable(): string
    {
        $rows = [
            '## Accuracy',
            '',
            '| Field | Accuracy | Floor |',
            '|---|---|---|',
        ];

        $floors = [
            'category' => GoldenScore::CATEGORY_FLOOR,
            'priority' => GoldenScore::PRIORITY_FLOOR,
        ];

        foreach (GoldenScore::FIELDS as $field) {
            $floor = $floors[$field] ?? null;

            $rows[] = sprintf(
                '| %s | %.1f%% | %s |',
                $field,
                $this->score->accuracy($field) * 100,
                $floor === null ? '—' : sprintf('%.0f%%', $floor * 100),
            );
        }

        $rows[] = sprintf('| **macro** | **%.1f%%** | — |', $this->score->macroAccuracy() * 100);

        return implode("\n", $rows);
    }

    private function calibrationTable(): string
    {
        $rows = [
            '## Confidence calibration',
            '',
            'Accuracy within each confidence bucket — a well-calibrated model is more often right when it is more confident.',
            '',
            '| Confidence | Predictions | Correct | Accuracy |',
            '|---|---|---|---|',
        ];

        foreach ($this->score->buckets() as $label => $bucket) {
            $accuracy = $bucket['total'] === 0 ? null : $bucket['correct'] / $bucket['total'];

            $rows[] = sprintf(
                '| %s | %d | %d | %s |',
                $label,
                $bucket['total'],
                $bucket['correct'],
                $accuracy === null ? '—' : sprintf('%.1f%%', $accuracy * 100),
            );
        }

        return implode("\n", $rows);
    }

    private function ambiguityLine(): string
    {
        $ambiguity = $this->score->ambiguity();

        if ($ambiguity['total'] === 0) {
            return '';
        }

        return sprintf(
            '**Ambiguous items**: %d of %d returned a minimum confidence below the threshold, i.e. correctly routed to a human.',
            $ambiguity['uncertain'],
            $ambiguity['total'],
        );
    }

    private function missesTable(): string
    {
        $misses = $this->score->misses();

        if ($misses === []) {
            return '';
        }

        $rows = [
            '## Misses',
            '',
            '| Item | Field | Expected | Predicted | Confidence |',
            '|---|---|---|---|---|',
        ];

        foreach ($misses as $miss) {
            $rows[] = sprintf(
                '| %s | %s | %s | %s | %.2f |',
                $miss['id'],
                $miss['field'],
                $miss['expected'],
                $miss['actual'],
                $miss['confidence'],
            );
        }

        return implode("\n", $rows)."\n";
    }

    private function failuresTable(): string
    {
        $failures = $this->score->failures();

        if ($failures === []) {
            return '';
        }

        $rows = ['## Failures', '', '| Item | Error | Message |', '|---|---|---|'];

        foreach ($failures as $failure) {
            $rows[] = sprintf(
                '| %s | `%s` | %s |',
                $failure['id'],
                $failure['error'],
                $this->cell($failure['message']),
            );
        }

        return implode("\n", $rows)."\n";
    }

    /**
     * Flatten an exception message into a single Markdown table cell: strip
     * newlines, neutralise pipes, and cap the length so a verbose API error
     * (e.g. a JSON-schema rejection) stays readable in the report.
     */
    private function cell(string $message): string
    {
        $flat = trim((string) preg_replace('/\s+/', ' ', $message));
        $flat = str_replace('|', '\\|', $flat);

        if (mb_strlen($flat) > 300) {
            $flat = mb_substr($flat, 0, 297).'…';
        }

        return $flat === '' ? '—' : $flat;
    }
}
