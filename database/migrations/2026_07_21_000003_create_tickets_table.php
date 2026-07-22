<?php

declare(strict_types=1);

use App\Enums\Sentiment;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// §6.4 tickets — triage fields stay nullable until the AI (or a human) fills
// them: intake must never depend on triage succeeding (invariant #2, FR-1.5).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('subject');
            $table->enum('status', TicketStatus::values())->default(TicketStatus::New->value);
            $table->enum('priority', TicketPriority::values())->nullable();
            $table->foreignUlid('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignUlid('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requester_name');
            $table->string('requester_email');
            $table->char('language', 2)->nullable();
            $table->enum('sentiment', Sentiment::values())->nullable();
            $table->text('summary')->nullable();
            $table->boolean('needs_manual_triage')->default(false);
            $table->timestamp('sla_due_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            // List filters (FR-3.1), SLA ordering (FR-3.3), manual queue (S5),
            // threading fallback + GDPR anonymization lookups (NFR-4).
            $table->index('status');
            $table->index('category_id');
            $table->index('assignee_id');
            $table->index('sla_due_at');
            $table->index('needs_manual_triage');
            $table->index('requester_email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
