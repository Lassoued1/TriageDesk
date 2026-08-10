<?php

declare(strict_types=1);

use App\Ai\ClaudeGateway;
use App\Ai\Exceptions\RateLimitedException;
use App\Ai\FakeClaudeGateway;
use App\Enums\AiCallPurpose;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/*
|--------------------------------------------------------------------------
| ai:ping — the incident question (DEPLOYMENT §10)
|--------------------------------------------------------------------------
|
| The runbook tells an operator to run this when triage jobs start retrying.
| It has to be true that a broken provider makes it exit non-zero.
|
*/

uses(RefreshDatabase::class);

it('reports success when Claude answers (§10)', function () {
    $fake = (new FakeClaudeGateway)->willReturn(['status' => 'ok']);
    $this->app->instance(ClaudeGateway::class, $fake);

    expect(Artisan::call('ai:ping'))->toBe(0)
        ->and($fake->requests)->toHaveCount(1)
        // No cache breakpoint on a prompt this short: it is far below the
        // provider's cacheable minimum, and asking would put a misleading cache
        // write in the ledger (§4.5).
        ->and($fake->requests[0]->cache)->toBeFalse()
        ->and($fake->requests[0]->purpose)->toBe(AiCallPurpose::Triage);
});

it('exits non-zero and names the failure when Claude does not (§10)', function () {
    $this->app->instance(ClaudeGateway::class, (new FakeClaudeGateway)->willThrow(new RateLimitedException));

    expect(Artisan::call('ai:ping'))->toBe(1)
        ->and(Artisan::output())->toContain('rate_limited');
});

it('goes through the gateway like every other call (invariant #3)', function () {
    // Not a detail: the ping's cost and latency belong in ai_calls with
    // everything else, or the cost dashboard quietly under-reports.
    $fake = (new FakeClaudeGateway)->willReturn(['status' => 'ok']);
    $this->app->instance(ClaudeGateway::class, $fake);

    Artisan::call('ai:ping');

    expect($fake->requests[0]->schema['additionalProperties'])->toBeFalse();
});
