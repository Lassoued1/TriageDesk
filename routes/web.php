<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\DemoLoginController;
use App\Http\Controllers\DownloadAttachmentController;
use App\Http\Controllers\ExportMetricsController;
use App\Http\Controllers\ExportTicketsController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\RerunTriageController;
use App\Http\Controllers\SendReplyController;
use App\Http\Controllers\StreamDraftController;
use App\Http\Controllers\SwitchLocaleController;
use App\Http\Controllers\Webhooks\InboundEmailController;
use App\Livewire\Admin\SettingsPage;
use App\Livewire\Analytics\Dashboards;
use App\Livewire\Auth\Login;
use App\Livewire\Knowledge\ArticleEditor;
use App\Livewire\Knowledge\ArticleIndex;
use App\Livewire\Public\TicketForm;
use App\Livewire\Workspace\KanbanBoard;
use App\Livewire\Workspace\ManualTriageQueue;
use App\Livewire\Workspace\TicketDetail;
use App\Livewire\Workspace\TicketList;
use Illuminate\Support\Facades\Route;

// S10: the demo landing for a signed-out visitor when demo mode is on, and the
// dashboard redirect otherwise (FR-6.4).
Route::get('/', HomeController::class)->name('home');

// One-click read-only guest sign-in (FR-6.4). 404s unless demo mode is on.
Route::post('/demo/login', DemoLoginController::class)
    ->middleware('throttle:6,1')
    ->name('demo.login');

// Public ticket form (FR-1.2) — un-authenticated intake channel; abuse
// protection (honeypot + per-IP rate limit) lives in the component (FR-1.7).
Route::get('/contact', TicketForm::class)->name('contact');

// Privacy notice (NFR-4) — public: the people it concerns have no account.
Route::get('/privacy', PrivacyController::class)->name('privacy');

// Locale switch (FR-6.3) — outside the auth group on purpose: the login screen
// and the contact form are where a French visitor lands first.
Route::post('/locale/{locale}', SwitchLocaleController::class)->name('locale.switch');

// Public inbound-email webhook (FR-1.1) — signature-verified, rate-limited.
Route::post('/webhooks/inbound-email', InboundEmailController::class)
    ->middleware('throttle:inbound-email')
    ->name('webhooks.inbound-email');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function (): void {
    // S7 dashboards (FR-5.1-5.3). Read-only, so guests reach them too (6.7).
    Route::get('/dashboard', Dashboards::class)->name('dashboard');

    // CSV exports (FR-5.4) — the tickets take the list's own filters, the
    // metrics take the dashboard's window. Both read what ViewTickets already
    // grants on screen, so neither needs a capability of its own.
    Route::get('/exports/tickets.csv', ExportTicketsController::class)->name('exports.tickets');
    Route::get('/exports/metrics.csv', ExportMetricsController::class)->name('exports.metrics');

    // Workspace (FR-3.1): Kanban board (S2) + filterable ticket list (S3).
    Route::get('/board', KanbanBoard::class)->name('board');
    Route::get('/tickets', TicketList::class)->name('tickets.index');
    // Manual triage queue (S5): untriaged + low-confidence tickets (FR-1.5 / FR-2.3).
    Route::get('/triage-queue', ManualTriageQueue::class)->name('triage.queue');
    // Ticket detail (S4): thread, notes, activity, assignment (FR-3.2 / FR-3.5).
    Route::get('/tickets/{ticket}', TicketDetail::class)->name('tickets.show');
    // Re-run triage on demand (§6.5, FR-2.5) — capability-checked in the controller.
    Route::post('/tickets/{ticket}/triage', RerunTriageController::class)->name('tickets.triage');
    // Streamed reply draft (§6.5, FR-4.3) — text/event-stream, drafts only:
    // this route cannot send anything to a customer (invariant #1).
    Route::post('/tickets/{ticket}/drafts', StreamDraftController::class)->name('tickets.drafts.stream');
    // The single outbound path to a customer (§6.5, FR-4.5). Every send records
    // the approving agent — there is no auto-send anywhere (invariant #1).
    Route::post('/tickets/{ticket}/reply', SendReplyController::class)->name('tickets.reply');
    // Attachment download (FR-1.6) — private disk, served behind auth.
    Route::get('/attachments/{attachment}', DownloadAttachmentController::class)->name('attachments.download');

    // Articles (S6): the help-centre corpus drafts are grounded in (FR-4.1).
    // Agents manage them too, so the gate is manage_articles, not manage_settings.
    Route::middleware('can:manage_articles')->group(function (): void {
        Route::get('/articles', ArticleIndex::class)->name('articles.index');
        Route::get('/articles/create', ArticleEditor::class)->name('articles.create');
        Route::get('/articles/{article}/edit', ArticleEditor::class)->name('articles.edit');
    });

    // Settings (S8): runtime-tunable configuration, admins only (FR-6.2 / §6.7).
    Route::get('/settings', SettingsPage::class)
        ->middleware('can:manage_settings')
        ->name('settings');

    Route::post('/logout', LogoutController::class)->name('logout');
});
