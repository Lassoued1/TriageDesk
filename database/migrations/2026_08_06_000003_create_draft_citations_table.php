<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// §6.4 draft_citations — which published articles grounded a given draft, and
// how strongly (FR-4.2). This is the record shown under the draft and the audit
// trail for a reply that was already sent.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('draft_citations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('reply_draft_id')->constrained('reply_drafts')->cascadeOnDelete();
            // Null once the article is retired: the citation is a statement about
            // what the model was given at generation time, so it must outlive the
            // article rather than disappear from a sent reply's history.
            $table->foreignUlid('article_id')->nullable()->constrained('articles')->nullOnDelete();
            // Snapshot, for exactly that reason — a citation with no readable
            // source is not a citation.
            $table->string('article_title');

            $table->unsignedSmallInteger('rank');
            // ts_rank_cd with normalisation 32 is bounded in [0,1); five decimals
            // keep neighbouring articles distinguishable.
            $table->decimal('score', 6, 5);
            $table->timestamps();

            $table->unique(['reply_draft_id', 'rank']);
            $table->index('article_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('draft_citations');
    }
};
