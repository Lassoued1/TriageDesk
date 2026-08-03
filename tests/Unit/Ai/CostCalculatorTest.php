<?php

declare(strict_types=1);

use App\Ai\CostCalculator;

/*
|--------------------------------------------------------------------------
| CostCalculator — euro cost from USD prices (SPEC §4.6, FR-2.4)
|--------------------------------------------------------------------------
|
| Pure unit tests: no framework, no DB. Pins the cost math the ai_calls log
| and the cost dashboard (FR-5.3) depend on.
|
*/

/** @return array<string, array<string, float>> */
function priceBook(): array
{
    return [
        'claude-opus-4-8' => ['input' => 5.0, 'output' => 25.0, 'cache_read' => 0.5, 'cache_write' => 6.25],
        'claude-haiku-4-5' => ['input' => 1.0, 'output' => 5.0, 'cache_read' => 0.1, 'cache_write' => 1.25],
    ];
}

it('computes euro cost from per-MTok USD prices and the fixed rate', function () {
    $calc = new CostCalculator(priceBook(), usdEurRate: 0.90);

    // 1M input tokens on Opus = $5.00 -> €4.50 at 0.90.
    expect($calc->costEur('claude-opus-4-8', 1_000_000, 0, 0, 0))->toBe(4.5);
});

it('prices input, output, cache reads and cache writes independently', function () {
    $calc = new CostCalculator(priceBook(), usdEurRate: 1.0);

    // (1000*5 + 500*25 + 2000*0.5 + 100*6.25) / 1e6 = 0.019125 USD -> €0.01913 at 1.0.
    expect($calc->costEur('claude-opus-4-8', 1000, 500, 2000, 100))->toBe(0.01913);
});

it('applies the USD->EUR rate', function () {
    $usd = new CostCalculator(priceBook(), usdEurRate: 1.0);
    $eur = new CostCalculator(priceBook(), usdEurRate: 0.92);

    expect($usd->costEur('claude-haiku-4-5', 2_000_000, 0, 0, 0))->toBe(2.0)
        ->and($eur->costEur('claude-haiku-4-5', 2_000_000, 0, 0, 0))->toBe(1.84);
});

it('rounds to five decimals to match numeric(10,5)', function () {
    $calc = new CostCalculator(priceBook(), usdEurRate: 1.0);

    // 1 input token on Haiku = 0.000001 USD -> rounds to 0.00000 at 5 dp.
    expect($calc->costEur('claude-haiku-4-5', 1, 0, 0, 0))->toBe(0.0)
        // 100 input tokens = 0.0001 USD -> 0.0001 exactly.
        ->and($calc->costEur('claude-haiku-4-5', 100, 0, 0, 0))->toBe(0.0001);
});

it('is zero when there are no tokens (a failed call still logs a row)', function () {
    $calc = new CostCalculator(priceBook(), usdEurRate: 0.92);

    expect($calc->costEur('claude-opus-4-8', 0, 0, 0, 0))->toBe(0.0);
});

it('throws for a model with no configured price', function () {
    $calc = new CostCalculator(priceBook(), usdEurRate: 0.92);

    expect(fn () => $calc->costEur('claude-unknown', 100, 0, 0, 0))
        ->toThrow(InvalidArgumentException::class);
});
