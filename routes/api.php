<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\TicketController;
use Illuminate\Support\Facades\Route;

// v1 REST intake (FR-1.3). Sanctum bearer-token auth; 60 requests/min per token
// (FR-1.7). Errors follow the JSON envelope { error: { code, message } } (§6.5).
Route::middleware(['auth:sanctum', 'throttle:api'])
    ->prefix('v1')
    ->group(function (): void {
        Route::post('/tickets', [TicketController::class, 'store'])->name('api.v1.tickets.store');
    });
