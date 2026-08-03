<?php

declare(strict_types=1);

use App\Enums\AiCallPurpose;
use App\Enums\AiCallStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// §6.4 ai_calls — one row per Claude call (FR-2.4). Every call the gateway makes
// is logged here with tokens, cache reads, computed euro cost, latency and
// outcome, so the AI is auditable and the cost dashboard (FR-5.3) is exact.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_calls', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->enum('purpose', AiCallPurpose::values());
            $table->string('model');
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->decimal('cost_eur', 10, 5)->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->enum('status', AiCallStatus::values());
            $table->string('error_code')->nullable();
            $table->timestamps();

            // Cost dashboard rolls up by purpose over time (FR-5.3); status
            // powers the error-rate and cache-hit metrics.
            $table->index(['purpose', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_calls');
    }
};
