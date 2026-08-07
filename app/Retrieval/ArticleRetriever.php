<?php

declare(strict_types=1);

namespace App\Retrieval;

use App\Enums\MessageKind;
use App\Models\Article;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Grounding retrieval (FR-4.2): the top-k published articles for a ticket,
 * ranked by weighted Postgres full-text search.
 *
 * Two decisions worth reading before changing anything here.
 *
 * **Query terms are chosen by Postgres, not by a word list.** The search vector
 * is built with the `simple` configuration (see the articles migration) because
 * the corpus is deliberately bilingual, which means stop words are indexed. They
 * are stripped here instead: a lexeme is dropped when either the English or the
 * French dictionary considers it noise. That borrows both stop-word lists from
 * the database rather than maintaining one in the repository, at the cost of
 * dropping the rare word that is content in one language and noise in the other
 * ("car"). Ranking plus the top-k cut absorbs that.
 *
 * **Terms are OR-ed, not AND-ed.** A support ticket is prose, not a search box;
 * `plainto_tsquery` and `websearch_to_tsquery` would AND every word and match
 * nothing. Relevance is then decided by the score, not by the match.
 */
final class ArticleRetriever
{
    /**
     * Ranked articles for the reply the agent is about to draft.
     */
    public function forTicket(Ticket $ticket): RetrievalResult
    {
        return $this->forText($this->queryTextFor($ticket));
    }

    public function forText(string $text): RetrievalResult
    {
        $text = Str::limit(trim($text), $this->maxQueryChars(), '');

        if ($text === '') {
            return RetrievalResult::empty();
        }

        $rows = $this->search($text);

        if ($rows === []) {
            return RetrievalResult::empty();
        }

        $articles = Article::query()
            ->whereIn('id', array_column($rows, 'id'))
            ->get()
            ->keyBy('id');

        $hits = [];

        foreach ($rows as $index => $row) {
            $article = $articles->get($row['id']);

            if (! $article instanceof Article) {
                continue; // Deleted between the two queries.
            }

            $hits[] = new RetrievedArticle($article, $index + 1, $row['score']);
        }

        return new RetrievalResult($hits);
    }

    /**
     * What the model is asked about: the subject, the triage summary when there
     * is one, and the newest customer message — the thread's current question
     * rather than its whole history.
     */
    private function queryTextFor(Ticket $ticket): string
    {
        // created_at alone is not a total order — messages can share a second —
        // and ULIDs are monotonic, so they break the tie by real arrival order.
        $latestCustomerMessage = $ticket->messages()
            ->where('kind', MessageKind::Customer->value)
            ->latest()
            ->latest('id')
            ->value('body_text');

        return trim(implode("\n", array_filter([
            $ticket->subject,
            $ticket->summary,
            $latestCustomerMessage,
        ])));
    }

    /**
     * @return list<array{id: string, score: float}>
     */
    private function search(string $text): array
    {
        /**
         * `terms` borrows the English and French stop-word lists from Postgres;
         * `q` folds what survives into a single OR-query. Everything the ticket
         * contributes is bound, never interpolated — quote_literal() only ever
         * sees lexemes the database itself produced.
         */
        $sql = <<<'SQL'
            WITH terms AS (
                SELECT lexeme
                FROM unnest(to_tsvector('simple', ?))
                WHERE length(lexeme) > 1
                  AND length(to_tsvector('english', lexeme)) > 0
                  AND length(to_tsvector('french', lexeme)) > 0
                  -- chr(), not literals: PDO scans the statement for placeholders
                  -- and reads a backslash inside quotes as an escape, which would
                  -- swallow the bindings that follow.
                  AND position(chr(39) in lexeme) = 0
                  AND position(chr(92) in lexeme) = 0
                ORDER BY length(lexeme) DESC, lexeme
                LIMIT ?
            ),
            q AS (
                SELECT to_tsquery('simple', string_agg(quote_literal(lexeme), ' | ')) AS query
                FROM terms
            ),
            ranked AS (
                SELECT
                    a.id AS id,
                    a.updated_at AS updated_at,
                    ts_rank_cd(a.search_vector, q.query, 32) AS score
                FROM articles a
                CROSS JOIN q
                WHERE a.published
                  AND a.search_vector @@ q.query
            )
            SELECT id, score
            FROM ranked
            WHERE score >= ?
            ORDER BY score DESC, updated_at DESC
            LIMIT ?
            SQL;

        $results = [];

        foreach (DB::select($sql, [$text, $this->maxQueryTerms(), $this->minScore(), $this->topK()]) as $row) {
            $columns = (array) $row;

            $results[] = ['id' => (string) $columns['id'], 'score' => (float) $columns['score']];
        }

        return $results;
    }

    private function topK(): int
    {
        return (int) config('ai.retrieval.top_k', 4);
    }

    private function minScore(): float
    {
        return (float) config('ai.retrieval.min_score', 0.25);
    }

    private function maxQueryTerms(): int
    {
        return (int) config('ai.retrieval.max_query_terms', 40);
    }

    private function maxQueryChars(): int
    {
        return (int) config('ai.retrieval.max_query_chars', 4000);
    }
}
