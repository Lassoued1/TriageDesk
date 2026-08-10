<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ai\ClaudeGateway;
use App\Ai\Exceptions\ClaudeException;
use App\Ai\StructuredRequest;
use App\Enums\AiCallPurpose;
use App\Support\Settings;
use Illuminate\Console\Command;

/**
 * Answers one question during an incident: is Claude reachable with this key?
 * (DEPLOYMENT §10.)
 *
 * Goes through the gateway like everything else (invariant #3), so the call
 * lands in `ai_calls` with its cost and latency — the ping is itself a data
 * point about the provider's health, and hiding it from the ledger would make
 * the cost dashboard subtly wrong.
 *
 * It spends a few tokens by design. That is the difference between this and
 * `triagedesk:preflight`, which only checks the key is present.
 */
final class AiPing extends Command
{
    protected $signature = 'ai:ping';

    protected $description = 'Call Claude once to prove the key and the network work (spends a few tokens).';

    public function handle(ClaudeGateway $gateway, Settings $settings): int
    {
        $model = $settings->triageModel();

        $request = new StructuredRequest(
            model: $model,
            system: 'You are a health check. Reply with ok.',
            userContent: 'ping',
            schema: [
                'type' => 'object',
                'properties' => ['status' => ['type' => 'string']],
                'required' => ['status'],
                'additionalProperties' => false,
            ],
            schemaName: 'health_check',
            maxTokens: 64,
            // No cache breakpoint: a prompt this short is far below the
            // provider's cacheable minimum (§4.5), and asking for one would put
            // a misleading cache write in the ledger.
            cache: false,
            purpose: AiCallPurpose::Triage,
        );

        $startedAt = microtime(true);

        try {
            $result = $gateway->structured($request);
        } catch (ClaudeException $e) {
            $this->components->error(sprintf('[%s] %s: %s', $model, $e->errorCode(), $e->getMessage()));

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            '%s answered in %d ms — %d in / %d out tokens.',
            $model,
            (int) ((microtime(true) - $startedAt) * 1000),
            $result->usage->inputTokens,
            $result->usage->outputTokens,
        ));

        return self::SUCCESS;
    }
}
