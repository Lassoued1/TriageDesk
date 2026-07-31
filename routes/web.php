<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Webhooks\InboundEmailController;
use App\Livewire\Auth\Login;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

// Public inbound-email webhook (FR-1.1) — signature-verified, rate-limited.
Route::post('/webhooks/inbound-email', InboundEmailController::class)
    ->middleware('throttle:inbound-email')
    ->name('webhooks.inbound-email');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function (): void {
    // Workspace placeholder — the kanban + list views land in tasks 1.7/1.8.
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::post('/logout', LogoutController::class)->name('logout');
});
