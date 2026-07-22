<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// §6.4 messages — author_id null means the customer wrote it. Cascade on
// ticket deletion supports the retention purge (NFR-4, tickets:purge).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->enum('kind', MessageKind::values());
            $table->foreignUlid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_email')->nullable();
            $table->text('body_text');
            $table->text('body_html')->nullable();
            $table->string('message_id_header')->nullable();
            $table->string('in_reply_to')->nullable();
            $table->timestamps();

            $table->index('ticket_id');
            // Threading matcher lookups (FR-1.4): Message-ID / References.
            $table->index('message_id_header');
            $table->index('in_reply_to');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
