<?php

declare(strict_types=1);

namespace App\Retrieval;

use App\Models\Article;

/**
 * One article the retriever selected, with its position and relevance score
 * (FR-4.2). Both travel with the article because both are persisted as a
 * citation and shown to the agent under the draft.
 */
final readonly class RetrievedArticle
{
    public function __construct(
        public Article $article,
        /** 1-based, in descending score order. */
        public int $rank,
        /** ts_rank_cd normalised into [0,1). */
        public float $score,
    ) {}
}
