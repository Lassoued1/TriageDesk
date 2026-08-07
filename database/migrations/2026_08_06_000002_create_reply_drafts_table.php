<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// §6.4 reply_drafts — one row per AI draft, kept alongside what was actually
// sent so the acceptance metric (FR-4.7 / FR-5.2) has both halves of the pair.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reply_drafts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignUlid('ai_call_id')->nullable()->constrained('ai_calls')->nullOnDelete();

            $table->text('draft_text');
            $table->text('sent_text')->nullable();
            $table->decimal('similarity', 4, 3)->nullable();
            // False when retrieval found nothing relevant — the "verify before
            // sending" banner (FR-4.6).
            $table->boolean('grounded')->default(false);

            // The HITL approver (invariant #1). restrictOnDelete, not
            // nullOnDelete: this id is the audit record proving a human approved
            // a customer-facing message, so removing the user must not quietly
            // erase it — and could not anyway without breaking the check below.
            $table->foreignUlid('sent_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('sent_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->timestamps();

            $table->index('ticket_id');
            // Acceptance rate: sent drafts bucketed by similarity over time (FR-5.2).
            $table->index(['similarity', 'created_at']);
        });

        // Invariant #1 in the schema itself: a draft cannot record sent text
        // without recording who approved it. The behaviour test (TC-DRA-06)
        // lands with the send flow; this makes the rule unbypassable even by a
        // raw INSERT that never goes through the application.
        DB::statement(
            'ALTER TABLE reply_drafts ADD CONSTRAINT reply_drafts_sent_requires_approver '
            .'CHECK (sent_text IS NULL OR sent_by IS NOT NULL)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('reply_drafts');
    }
};
