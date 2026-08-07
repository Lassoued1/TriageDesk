<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Ai\ClaudeGateway;
use App\Ai\Exceptions\ClaudeException;
use App\Ai\Prompts\DraftPrompt;
use App\Enums\Capability;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Retrieval\ArticleRetriever;
use App\Retrieval\RetrievalResult;
use App\Retrieval\RetrievedArticle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * POST /tickets/{ticket}/drafts — the streamed reply draft (§6.5, FR-4.3).
 *
 * Emits `delta` while the model writes, then `citations`, then `done`; a
 * provider failure ends the stream with `error` instead. That ordering is the
 * published contract (TC-DRA-03): citations are sent once the draft they
 * grounded actually exists, so the panel can never show sources for text the
 * agent never received.
 *
 * This endpoint drafts and nothing else. It never sends, and the row it writes
 * has `sent_by` null — sending is a separate, explicitly approved action
 * (invariant #1, FR-4.5).
 */
final class StreamDraftController extends Controller
{
    public function __invoke(
        Request $request,
        Ticket $ticket,
        ArticleRetriever $retriever,
        ClaudeGateway $claude,
    ): StreamedResponse {
        Gate::authorize(Capability::GenerateDraft->value);

        // Retrieval runs before the response opens: it is a plain query, and a
        // failure here should be an ordinary error page rather than a half-open
        // event stream the browser has to interpret.
        $retrieval = $retriever->forTicket($ticket);
        $prompt = DraftPrompt::request($ticket, $retrieval);

        return response()->stream(function () use ($ticket, $retrieval, $prompt, $claude): void {
            try {
                $result = $claude->stream($prompt, function (string $delta): void {
                    $this->emit('delta', ['text' => $delta]);
                });
            } catch (ClaudeException $e) {
                $this->emit('error', ['code' => $e->errorCode(), 'retryable' => $e->retryable()]);

                return;
            }

            $draft = ReplyDraft::create([
                'ticket_id' => $ticket->id,
                'ai_call_id' => $result->aiCallId,
                'draft_text' => $result->text,
                'grounded' => $retrieval->grounded(),
            ]);

            $draft->recordCitations($retrieval);

            $this->emit('citations', ['articles' => $this->citations($retrieval)]);
            $this->emit('done', ['draft_id' => $draft->id, 'grounded' => $draft->grounded]);
        }, headers: [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store',
            // Without this nginx buffers the whole response and the "streamed"
            // draft arrives in one lump (§6.5 / DEPLOYMENT).
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * @return list<array{id: string, title: string, score: float}>
     */
    private function citations(RetrievalResult $retrieval): array
    {
        return array_map(
            static fn (RetrievedArticle $hit): array => [
                'id' => $hit->article->id,
                'title' => $hit->article->title,
                'score' => round($hit->score, 3),
            ],
            $retrieval->hits,
        );
    }

    /**
     * One SSE frame. Flushed immediately — the point of the endpoint is that
     * the agent sees the reply build, not that it arrives complete.
     *
     * @param  array<string, mixed>  $data
     */
    private function emit(string $event, array $data): void
    {
        echo 'event: '.$event."\n";
        echo 'data: '.json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n\n";

        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }
}
