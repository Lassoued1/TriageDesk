<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Ai\ClaudeGateway;
use App\Ai\Exceptions\ClaudeException;
use App\Ai\Exceptions\InvalidStructuredOutputException;
use App\Ai\Prompts\TriagePrompt;
use App\Ai\TriagePayload;
use App\Enums\TriageOutcome;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TriageResult;
use App\Support\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Classifies a ticket with Claude and applies the labels (FR-2.1/2.2/2.3).
 *
 * Error routing follows §4.1 and NFR-2:
 *  - rate limit / 5xx  → rethrown so the queue retries with backoff (3 attempts);
 *                        after the last attempt, failed() flags manual triage.
 *  - invalid output    → retried exactly once inline; still invalid → manual
 *                        queue, outcome invalid_output (TC-TRI-02 / TC-TRI-03).
 *  - refusal / 4xx     → no retry, straight to the manual queue.
 *  - low confidence    → labels withheld entirely, manual queue (TC-TRI-04).
 *
 * Idempotent: re-running replaces the ticket's labels and writes a fresh
 * triage_results row, so a retry can never double-apply (NFR-2).
 */
final class TriageTicket implements ShouldQueue
{
    use Queueable;

    /** Three attempts with exponential backoff (NFR-2). */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(public string $ticketId) {}

    public function handle(ClaudeGateway $gateway, TriagePrompt $prompt): void
    {
        $ticket = Ticket::find($this->ticketId);

        if ($ticket === null) {
            return;
        }

        /** @var list<string> $categories */
        $categories = Category::query()
            ->where('active', true)
            ->orderBy('name')
            ->pluck('slug')
            ->all();

        if ($categories === []) {
            // Nothing to classify into: a config gap, not a model failure.
            $this->routeToManualQueue($ticket, TriageOutcome::Failed, null);

            return;
        }

        $request = $prompt->build($ticket->subject, $this->ticketBody($ticket), $categories);

        try {
            try {
                $result = $gateway->structured($request);
                $payload = TriagePayload::fromArray($result->data, $categories);
                $aiCallId = $result->aiCallId;
            } catch (InvalidStructuredOutputException) {
                // Exactly one inline retry on a contract violation (FR-2.2).
                $result = $gateway->structured($request);
                $payload = TriagePayload::fromArray($result->data, $categories);
                $aiCallId = $result->aiCallId;
            }
        } catch (InvalidStructuredOutputException $e) {
            $this->routeToManualQueue($ticket, TriageOutcome::InvalidOutput, $e->aiCallId);

            return;
        } catch (ClaudeException $e) {
            if ($e->retryable()) {
                // Let the queue back off and retry (NFR-2); failed() handles the
                // final attempt.
                throw $e;
            }

            $this->routeToManualQueue($ticket, TriageOutcome::Failed, $e->aiCallId);

            return;
        }

        // Read at run time, not at dispatch: an admin change applies to the very
        // next job without a redeploy (FR-6.2, TC-ADM-01).
        $threshold = app(Settings::class)->confidenceThreshold();
        $minConfidence = $payload->minConfidence();

        if ($minConfidence < $threshold) {
            // Uncertain: record the confidences so the queue can highlight the
            // weak field, but apply nothing (FR-2.3, TC-TRI-04).
            $this->record($ticket, $payload, TriageOutcome::LowConfidence, $aiCallId);
            $ticket->update(['needs_manual_triage' => true]);

            return;
        }

        DB::transaction(function () use ($ticket, $payload, $aiCallId): void {
            $ticket->update([
                'category_id' => Category::where('slug', $payload->category)->value('id'),
                'priority' => $payload->priority,
                'sentiment' => $payload->sentiment,
                'language' => $payload->language,
                'summary' => $payload->summary,
                'needs_manual_triage' => false,
            ]);

            $this->record($ticket, $payload, TriageOutcome::Applied, $aiCallId);
        });
    }

    /**
     * The queue exhausted its retries (rate limit / 5xx): the ticket must still
     * reach a human rather than sit unlabelled (FR-1.5, invariant #2).
     */
    public function failed(?Throwable $exception): void
    {
        $ticket = Ticket::find($this->ticketId);

        if ($ticket === null) {
            return;
        }

        $aiCallId = $exception instanceof ClaudeException ? $exception->aiCallId : null;

        $this->routeToManualQueue($ticket, TriageOutcome::Failed, $aiCallId);
    }

    /**
     * Flag the ticket for a human and record why, applying no labels.
     */
    private function routeToManualQueue(Ticket $ticket, TriageOutcome $outcome, ?string $aiCallId): void
    {
        DB::transaction(function () use ($ticket, $outcome, $aiCallId): void {
            $ticket->update(['needs_manual_triage' => true]);

            TriageResult::create([
                'ticket_id' => $ticket->id,
                'ai_call_id' => $aiCallId,
                'outcome' => $outcome,
            ]);
        });
    }

    private function record(Ticket $ticket, TriagePayload $payload, TriageOutcome $outcome, ?string $aiCallId): void
    {
        TriageResult::create([
            'ticket_id' => $ticket->id,
            'ai_call_id' => $aiCallId,
            'category_value' => $payload->category,
            'category_confidence' => $payload->categoryConfidence,
            'priority_value' => $payload->priority->value,
            'priority_confidence' => $payload->priorityConfidence,
            'sentiment_value' => $payload->sentiment->value,
            'sentiment_confidence' => $payload->sentimentConfidence,
            'language_value' => $payload->language,
            'language_confidence' => $payload->languageConfidence,
            'summary' => $payload->summary,
            'min_confidence' => $payload->minConfidence(),
            'outcome' => $outcome,
        ]);
    }

    /**
     * The customer's latest message is what gets classified.
     */
    private function ticketBody(Ticket $ticket): string
    {
        return (string) $ticket->messages()
            ->customerFacing()
            ->latest()
            ->value('body_text');
    }
}
