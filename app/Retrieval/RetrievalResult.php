<?php

declare(strict_types=1);

namespace App\Retrieval;

/**
 * What retrieval found for one ticket (FR-4.2): the ranked articles, plus the
 * one fact the drafting pipeline branches on — whether anything cleared the
 * relevance floor. An empty result is not an error; it produces a draft flagged
 * "ungrounded — verify before sending" (FR-4.6).
 */
final readonly class RetrievalResult
{
    /**
     * @param  list<RetrievedArticle>  $hits  ordered by descending score
     */
    public function __construct(public array $hits) {}

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * The FR-4.6 decision: a draft is grounded when at least one published
     * article cleared the floor.
     */
    public function grounded(): bool
    {
        return $this->hits !== [];
    }

    public function isEmpty(): bool
    {
        return $this->hits === [];
    }

    public function count(): int
    {
        return count($this->hits);
    }

    public function topScore(): ?float
    {
        return $this->hits[0]->score ?? null;
    }

    /**
     * @return list<string>
     */
    public function articleIds(): array
    {
        return array_map(static fn (RetrievedArticle $hit): string => $hit->article->id, $this->hits);
    }
}
