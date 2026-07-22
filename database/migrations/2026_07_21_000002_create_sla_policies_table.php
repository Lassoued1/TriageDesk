<?php

declare(strict_types=1);

use App\Enums\TicketPriority;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// §6.4 sla_policies — per-priority first-response targets (FR-3.3).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sla_policies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->enum('priority', TicketPriority::values())->unique();
            $table->unsignedInteger('first_response_minutes');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sla_policies');
    }
};
