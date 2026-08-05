<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ai\ClaudeGateway;
use App\Ai\CostCalculator;
use App\Ai\Exceptions\ClaudeException;
use App\Ai\Prompts\TriagePrompt;
use App\Ai\TriagePayload;
use App\Support\GoldenReport;
use App\Support\GoldenScore;
use App\Support\Settings;
use Illuminate\Console\Command;
use JsonException;

/**
 * Runs the golden set against the real triage pipeline and writes a regression
 * report (SPEC §4.7, TEST_PLAN §6).
 *
 * This command spends real tokens: it is CI-only by design (CLAUDE.md). It
 * refuses to start outside CI unless --force is passed deliberately, so it can
 * never fire by accident on a developer machine — or from an agent running the
 * test suite.
 */
final class GoldenRun extends Command
{
    protected $signature = 'ai:golden-run
        {--force : Run outside CI anyway — spends real tokens}
        {--file= : Golden set path (defaults to the committed fixture)}
        {--report= : Where to write the report (defaults to storage/golden-report.md)}';

    protected $description = 'Run the golden set through the triage pipeline and write an accuracy report (CI only).';

    public function handle(ClaudeGateway $gateway, TriagePrompt $prompt, Settings $settings, CostCalculator $cost): int
    {
        if (! $this->isAllowed()) {
            $this->components->error(
                'ai:golden-run calls the live Claude API and is CI-only (CLAUDE.md). '
                .'Pass --force if you really mean to spend tokens here.'
            );

            return self::FAILURE;
        }

        $path = $this->stringOption('file') ?? base_path('tests/Fixtures/golden/tickets.jsonl');

        try {
            $items = $this->loadItems($path);
        } catch (JsonException $e) {
            $this->components->error("Malformed golden set [{$path}]: {$e->getMessage()}");

            return self::FAILURE;
        }

        if ($items === []) {
            $this->components->error("No golden items found in [{$path}].");

            return self::FAILURE;
        }

        $model = $settings->triageModel();
        $threshold = $settings->confidenceThreshold();
        $categories = $this->categoriesOf($items);
        $score = new GoldenScore($threshold);

        $this->components->info(sprintf('Running %d golden items against %s…', count($items), $model));
        $progress = $this->output->createProgressBar(count($items));

        foreach ($items as $item) {
            $this->runOne($item, $gateway, $prompt, $cost, $categories, $score);
            $progress->advance();
        }

        $progress->finish();
        $this->newLine(2);

        $reportPath = $this->stringOption('report') ?? storage_path('golden-report.md');
        $report = (new GoldenReport($score, $model, TriagePrompt::VERSION, $threshold))->render();

        file_put_contents($reportPath, $report);

        $this->line($score->summaryLine());
        $this->components->info("Report written to {$reportPath}");

        // Accuracy thresholds stay advisory (TEST_PLAN §6): a regression shows up
        // in the report but never blocks a build. A total wipe-out is different —
        // if not a single item scored, every Claude call failed (auth, credit,
        // schema), which is an outright failure, not a regression to note.
        if ($score->scored() === 0) {
            $this->components->error(
                'Every golden item failed — no item scored. The Claude pipeline is broken '
                .'(auth, credit, or request), not merely regressed. See the failures table.'
            );

            return self::FAILURE;
        }

        // Advisory only (TEST_PLAN §6): a regression is visible in the report and
        // the summary, but never blocks a build.
        return self::SUCCESS;
    }

    /**
     * @param  array{id: string, subject: string, body: string, expected: array<string, string>, ambiguous: bool}  $item
     * @param  list<string>  $categories
     */
    private function runOne(
        array $item,
        ClaudeGateway $gateway,
        TriagePrompt $prompt,
        CostCalculator $cost,
        array $categories,
        GoldenScore $score,
    ): void {
        try {
            $result = $gateway->structured($prompt->build($item['subject'], $item['body'], $categories));
            $payload = TriagePayload::fromArray($result->data, $categories);
        } catch (ClaudeException $e) {
            $score->recordFailure($item, $e::class, $e->getMessage());

            return;
        }

        $score->record($item, $payload);
        $score->addCost($cost->costEur(
            $result->usage->model,
            $result->usage->inputTokens,
            $result->usage->outputTokens,
            $result->usage->cacheReadInputTokens,
            $result->usage->cacheCreationInputTokens,
        ));
    }

    /**
     * CI sets $CI=true; everywhere else needs an explicit --force.
     */
    private function isAllowed(): bool
    {
        return $this->option('force') === true || config('ai.golden_run_allowed') === true;
    }

    /**
     * @return list<array{id: string, subject: string, body: string, expected: array<string, string>, ambiguous: bool}>
     *
     * @throws JsonException
     */
    private function loadItems(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $items = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

            $expected = $decoded['expected'] ?? [];

            $items[] = [
                'id' => (string) ($decoded['id'] ?? ''),
                'subject' => (string) ($decoded['subject'] ?? ''),
                'body' => (string) ($decoded['body'] ?? ''),
                'expected' => is_array($expected) ? array_map(strval(...), $expected) : [],
                'ambiguous' => (bool) ($decoded['ambiguous'] ?? false),
            ];
        }

        return $items;
    }

    /**
     * The category set comes from the golden labels themselves, so a run does
     * not depend on whatever happens to be seeded in the database.
     *
     * @param  list<array{id: string, subject: string, body: string, expected: array<string, string>, ambiguous: bool}>  $items
     * @return list<string>
     */
    private function categoriesOf(array $items): array
    {
        $categories = [];

        foreach ($items as $item) {
            $category = $item['expected']['category'] ?? '';

            if ($category !== '' && ! in_array($category, $categories, true)) {
                $categories[] = $category;
            }
        }

        sort($categories);

        return $categories;
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
