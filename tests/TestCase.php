<?php

declare(strict_types=1);

namespace Tests;

use App\Ai\ClaudeGateway;
use App\Ai\FakeClaudeGateway;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * No test may ever reach the live Claude API (TEST_PLAN.md §3.3). Binding an
     * unscripted fake by default means an unexpected call fails loudly with a
     * LogicException instead of silently going out to the network; tests that
     * exercise the AI override this binding with their own scripted gateway.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app?->instance(ClaudeGateway::class, new FakeClaudeGateway);
    }
}
