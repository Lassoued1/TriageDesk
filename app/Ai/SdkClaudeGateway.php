<?php

declare(strict_types=1);

namespace App\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Messages\CacheControlEphemeral;
use Anthropic\Messages\JSONOutputFormat;
use Anthropic\Messages\Message;
use Anthropic\Messages\MessageParam;
use Anthropic\Messages\OutputConfig;
use Anthropic\Messages\StopReason;
use Anthropic\Messages\TextBlock;
use Anthropic\Messages\TextBlockParam;
use App\Ai\Exceptions\ClientErrorException;
use App\Ai\Exceptions\InvalidStructuredOutputException;
use App\Ai\Exceptions\RateLimitedException;
use App\Ai\Exceptions\RefusalException;
use App\Ai\Exceptions\TransientServerException;
use JsonException;

/**
 * The production ClaudeGateway — the only class in the codebase that talks to
 * the Anthropic SDK (SPECIFICATION.md §4.1, invariant #3; TC-ARC-01).
 *
 * Responsibilities kept here, behind the seam:
 *  - build the structured-output request (json_schema format, §4.3) with the
 *    prompt-cache breakpoint at the end of the stable system prefix (§4.5);
 *  - translate the SDK's typed exception chain into the App\Ai\Exceptions
 *    domain errors so callers route retry-vs-manual without importing Anthropic\;
 *  - surface a stop_reason "refusal" as a domain RefusalException (§4.1).
 *
 * Per-call cost/token logging into ai_calls is layered on in task 2.2.
 */
final class SdkClaudeGateway implements ClaudeGateway
{
    public function __construct(private readonly Client $client) {}

    /**
     * Build a gateway from an API key, keeping SDK construction inside App\Ai.
     */
    public static function fromApiKey(string $apiKey): self
    {
        return new self(new Client(apiKey: $apiKey));
    }

    public function structured(StructuredRequest $request): StructuredResult
    {
        // Stable-first assembly (§4.5): when caching, send the system prompt as a
        // single text block carrying the ephemeral cache breakpoint at its end,
        // so the per-ticket user turn stays outside the cached prefix.
        $system = $request->cache
            ? [TextBlockParam::with(text: $request->system, cacheControl: CacheControlEphemeral::with())]
            : $request->system;

        $startedAt = hrtime(true);

        try {
            $message = $this->client->messages->create(
                maxTokens: $request->maxTokens,
                messages: [MessageParam::with(content: $request->userContent, role: 'user')],
                model: $request->model,
                outputConfig: OutputConfig::with(
                    format: JSONOutputFormat::with(schema: $request->schema),
                ),
                system: $system,
            );
        } catch (RateLimitException $e) {
            throw new RateLimitedException($e->getMessage(), $this->retryAfterSeconds($e), $e);
        } catch (InternalServerException $e) {
            throw new TransientServerException($e->getMessage(), 0, $e);
        } catch (APIConnectionException $e) {
            // Network failures and timeouts are worth retrying (NFR-2).
            throw new TransientServerException($e->getMessage(), 0, $e);
        } catch (APIStatusException $e) {
            // Any other HTTP status: 5xx is transient, everything else fails fast.
            if ($e->status !== null && $e->status >= 500) {
                throw new TransientServerException($e->getMessage(), 0, $e);
            }

            throw new ClientErrorException($e->getMessage(), 0, $e);
        } catch (AnthropicException $e) {
            throw new ClientErrorException($e->getMessage(), 0, $e);
        }

        $latencyMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);

        if ($message->stopReason === StopReason::REFUSAL->value) {
            throw new RefusalException('The model refused to answer this request.');
        }

        return new StructuredResult(
            $this->firstJsonObject($message),
            $this->usage($message, $latencyMs),
        );
    }

    /**
     * The first text block of the response, decoded as a JSON object.
     *
     * @return array<string, mixed>
     */
    private function firstJsonObject(Message $message): array
    {
        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                return $this->decodeJsonObject($block->text);
            }
        }

        throw new InvalidStructuredOutputException('The response contained no text block.');
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonObject(string $json): array
    {
        try {
            $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidStructuredOutputException('The response was not valid JSON.', 0, $e);
        }

        if (! is_array($decoded)) {
            throw new InvalidStructuredOutputException('The response JSON was not an object.');
        }

        $object = [];
        foreach ($decoded as $key => $value) {
            $object[(string) $key] = $value;
        }

        return $object;
    }

    private function usage(Message $message, int $latencyMs): Usage
    {
        return new Usage(
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            cacheReadInputTokens: $message->usage->cacheReadInputTokens ?? 0,
            cacheCreationInputTokens: $message->usage->cacheCreationInputTokens ?? 0,
            latencyMs: $latencyMs,
            stopReason: $message->stopReason ?? StopReason::END_TURN->value,
        );
    }

    private function retryAfterSeconds(APIStatusException $e): ?int
    {
        $header = $e->response?->getHeaderLine('retry-after') ?? '';

        return is_numeric($header) ? (int) $header : null;
    }
}
