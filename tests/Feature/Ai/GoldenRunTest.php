<?php

declare(strict_types=1);

use App\Ai\ClaudeGateway;
use App\Ai\Exceptions\ClientErrorException;
use App\Ai\Exceptions\TransientServerException;
use App\Ai\FakeClaudeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| ai:golden-run — the AI regression harness (SPEC §4.7, TEST_PLAN §6)
|--------------------------------------------------------------------------
|
| Driven entirely through the fake gateway: the command must never reach the
| live API from a test. The first test pins the safety guard itself.
|
*/

uses(RefreshDatabase::class);

/**
 * A tiny golden set written to a temp file, so the tests do not depend on the
 * 30 committed fixtures.
 *
 * @param  list<array<string, mixed>>  $items
 */
function goldenFile(array $items): string
{
    $path = tempnam(sys_get_temp_dir(), 'golden').'.jsonl';
    $lines = array_map(fn (array $item): string => (string) json_encode($item), $items);
    file_put_contents($path, implode("\n", $lines)."\n");

    return $path;
}

/**
 * @return array<string, mixed>
 */
function goldenItem(string $id, string $category, bool $ambiguous = false): array
{
    return [
        'id' => $id,
        'subject' => "Subject {$id}",
        'body' => "Body {$id}",
        'expected' => ['category' => $category, 'priority' => 'P2', 'sentiment' => 'neutral', 'language' => 'en'],
        'ambiguous' => $ambiguous,
    ];
}

/**
 * @return array<string, mixed>
 */
function triageAnswer(string $category, float $confidence = 0.95): array
{
    return [
        'category' => ['value' => $category, 'confidence' => $confidence],
        'priority' => ['value' => 'P2', 'confidence' => $confidence],
        'sentiment' => ['value' => 'neutral', 'confidence' => $confidence],
        'language' => ['value' => 'en', 'confidence' => $confidence],
        'summary' => 'A summary.',
    ];
}

it('refuses to run outside CI — it spends real tokens (CLAUDE.md, §4.7)', function () {
    $this->artisan('ai:golden-run')
        ->assertExitCode(1);
})->skip(fn (): bool => (bool) env('CI'), 'The guard only trips outside CI.');

it('scores a perfect run and writes the report (§4.7)', function () {
    app()->instance(ClaudeGateway::class, (new FakeClaudeGateway)->alwaysReturn(triageAnswer('billing')));

    $file = goldenFile([goldenItem('g01', 'billing'), goldenItem('g02', 'billing')]);
    $report = tempnam(sys_get_temp_dir(), 'report').'.md';

    $this->artisan('ai:golden-run', ['--force' => true, '--file' => $file, '--report' => $report])
        ->assertExitCode(0);

    $written = (string) file_get_contents($report);

    expect($written)->toContain('# Golden-set report')
        ->and($written)->toContain('No regression')
        ->and($written)->toContain('| **macro** | **100.0%** |')
        ->and($written)->toContain('## Confidence calibration');
});

it('reports misses and warns below the category floor (TEST_PLAN §6)', function () {
    // Always answers "billing" while half the set expects "technical".
    app()->instance(ClaudeGateway::class, (new FakeClaudeGateway)->alwaysReturn(triageAnswer('billing')));

    $file = goldenFile([
        goldenItem('g01', 'billing'),
        goldenItem('g02', 'technical'),
        goldenItem('g03', 'technical'),
        goldenItem('g04', 'technical'),
    ]);
    $report = tempnam(sys_get_temp_dir(), 'report').'.md';

    $this->artisan('ai:golden-run', ['--force' => true, '--file' => $file, '--report' => $report])->assertExitCode(0);

    $written = (string) file_get_contents($report);

    expect($written)->toContain('Advisory warnings')
        ->and($written)->toContain('Category accuracy 25.0% is below the 85% floor.')
        ->and($written)->toContain('## Misses')
        ->and($written)->toContain('| g02 | category | technical | billing |');
});

it('flags an over-confident answer on an ambiguous item (calibration, TEST_PLAN §6)', function () {
    config()->set('ai.confidence_threshold', 0.70);
    app()->instance(ClaudeGateway::class, (new FakeClaudeGateway)->alwaysReturn(triageAnswer('billing', 0.99)));

    $file = goldenFile([goldenItem('g01', 'billing', ambiguous: true)]);
    $report = tempnam(sys_get_temp_dir(), 'report').'.md';

    $this->artisan('ai:golden-run', ['--force' => true, '--file' => $file, '--report' => $report])->assertExitCode(0);

    expect((string) file_get_contents($report))
        ->toContain('1 of 1 ambiguous items came back over-confident');
});

it('credits an ambiguous item that correctly hesitates (calibration, TEST_PLAN §6)', function () {
    config()->set('ai.confidence_threshold', 0.70);
    app()->instance(ClaudeGateway::class, (new FakeClaudeGateway)->alwaysReturn(triageAnswer('billing', 0.40)));

    $file = goldenFile([goldenItem('g01', 'billing', ambiguous: true)]);
    $report = tempnam(sys_get_temp_dir(), 'report').'.md';

    $this->artisan('ai:golden-run', ['--force' => true, '--file' => $file, '--report' => $report])->assertExitCode(0);

    expect((string) file_get_contents($report))
        ->toContain('1 of 1 returned a minimum confidence below the threshold');
});

it('records a failed call without aborting the run (§4.1)', function () {
    app()->instance(ClaudeGateway::class, (new FakeClaudeGateway)
        ->willThrow(new TransientServerException('provider down'))
        ->alwaysReturn(triageAnswer('billing')));

    $file = goldenFile([goldenItem('g01', 'billing'), goldenItem('g02', 'billing')]);
    $report = tempnam(sys_get_temp_dir(), 'report').'.md';

    $this->artisan('ai:golden-run', ['--force' => true, '--file' => $file, '--report' => $report])->assertExitCode(0);

    $written = (string) file_get_contents($report);

    // One item failed, the other still scored.
    expect($written)->toContain('## Failures')
        ->and($written)->toContain('g01')
        ->and($written)->toContain('| Items scored | 1 |');
});

it('fails the run and surfaces the error when every item fails (§4.7)', function () {
    // A broken credential fails all 30 calls the same way; a "SUCCESS" run with
    // zero scored items would hide it. The command must exit non-zero and the
    // report must carry the underlying message, not just the exception class.
    app()->instance(ClaudeGateway::class, (new FakeClaudeGateway)
        ->alwaysThrow(new ClientErrorException('invalid x-api-key')));

    $file = goldenFile([goldenItem('g01', 'billing'), goldenItem('g02', 'billing')]);
    $report = tempnam(sys_get_temp_dir(), 'report').'.md';

    $this->artisan('ai:golden-run', ['--force' => true, '--file' => $file, '--report' => $report])
        ->assertExitCode(1);

    expect((string) file_get_contents($report))
        ->toContain('## Failures')
        ->toContain('ClientErrorException')
        ->toContain('invalid x-api-key');
});

it('fails cleanly on an empty golden set', function () {
    $file = goldenFile([]);

    $this->artisan('ai:golden-run', ['--force' => true, '--file' => $file])->assertExitCode(1);
});

it('ships a golden set matching the specified composition (TEST_PLAN §6)', function () {
    $lines = file(base_path('tests/Fixtures/golden/tickets.jsonl'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    expect($lines)->not->toBeFalse();

    $categories = $languages = [];
    $negative = $ambiguous = 0;
    $ids = [];

    foreach ($lines as $line) {
        $item = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $ids[] = $item['id'];
        $categories[$item['expected']['category']] = ($categories[$item['expected']['category']] ?? 0) + 1;
        $languages[$item['expected']['language']] = ($languages[$item['expected']['language']] ?? 0) + 1;
        $negative += $item['expected']['sentiment'] === 'negative' ? 1 : 0;
        $ambiguous += ($item['ambiguous'] ?? false) ? 1 : 0;
    }

    expect($lines)->toHaveCount(30)
        ->and(array_unique($ids))->toHaveCount(30)
        ->and($categories)->toHaveCount(4)
        ->and(min($categories))->toBeGreaterThanOrEqual(5)
        ->and($languages['fr'])->toBe(18)
        ->and($languages['en'])->toBe(12)
        ->and($negative)->toBeGreaterThanOrEqual(6)
        ->and($ambiguous)->toBe(3);
});
