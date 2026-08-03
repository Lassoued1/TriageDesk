<?php

declare(strict_types=1);

use App\Enums\TriageOutcome;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// §6.4 triage_results — one row per triage run (FR-2.1/2.2/2.3), including the
// runs that failed. Confidences are stored even when labels are withheld, so the
// manual queue can show which field was uncertain (TC-TRI-04).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('triage_results', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ticket_id')->constrained('tickets')->cascadeOnDelete();
            // Null when the call never produced a logged row (or it was purged).
            $table->foreignUlid('ai_call_id')->nullable()->constrained('ai_calls')->nullOnDelete();

            $table->string('category_value')->nullable();
            $table->decimal('category_confidence', 4, 3)->nullable();
            $table->string('priority_value')->nullable();
            $table->decimal('priority_confidence', 4, 3)->nullable();
            $table->string('sentiment_value')->nullable();
            $table->decimal('sentiment_confidence', 4, 3)->nullable();
            $table->string('language_value')->nullable();
            $table->decimal('language_confidence', 4, 3)->nullable();

            $table->text('summary')->nullable();
            $table->decimal('min_confidence', 4, 3)->nullable();
            $table->enum('outcome', TriageOutcome::values());
            $table->timestamps();

            $table->index('ticket_id');
            // Manual-triage rate + confidence distribution on the AI dashboard (FR-5.2).
            $table->index(['outcome', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('triage_results');
    }
};
