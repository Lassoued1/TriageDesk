<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// §6.4 articles — the help-centre corpus reply drafts are grounded in (FR-4.1).
// Only `published` rows are ever retrieved; drafts stay out of the model's context.
return new class extends Migration
{
    /**
     * Weighted search vector (FR-4.2): title carries weight A, body weight B, so
     * a term in a heading outranks the same term buried in prose.
     *
     * The text-search configuration is `simple` on purpose. Stemming and stop-word
     * lists are per-language, but the corpus is deliberately mixed FR/EN (a French
     * ticket may be answered from English articles, §8 demo script) and a stored
     * generated column cannot pick a configuration per row — its expression must be
     * IMMUTABLE, which rules out deriving the config from a column. `simple` keeps
     * both languages symmetric and matches the product nouns and error codes that
     * actually carry cross-language signal. The cost is that stop words stay in the
     * index; precision is therefore enforced query-side by the relevance floor in
     * the retrieval service (FR-4.6). Semantic cross-language retrieval is the
     * documented pgvector upgrade path (§12).
     */
    private const SEARCH_VECTOR = <<<'SQL'
        setweight(to_tsvector('simple', coalesce(title, '')), 'A') ||
        setweight(to_tsvector('simple', coalesce(body_md, '')), 'B')
        SQL;

    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('body_md');
            $table->boolean('published')->default(false);
            // Who last touched it — kept for the article list, cleared rather than
            // cascading so removing an author never deletes knowledge.
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Retrieval only ever looks at published articles (FR-4.1).
            $table->index(['published', 'updated_at']);
        });

        // Postgres-specific, so it is raw rather than Blueprint: a stored generated
        // column keeps the vector in sync with title/body without a trigger or an
        // observer that a bulk update could bypass.
        DB::statement(
            'ALTER TABLE articles ADD COLUMN search_vector tsvector '
            .'GENERATED ALWAYS AS ('.self::SEARCH_VECTOR.') STORED'
        );

        DB::statement('CREATE INDEX articles_search_vector_index ON articles USING GIN (search_vector)');
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
