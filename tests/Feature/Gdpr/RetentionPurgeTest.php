<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\AiCall;
use App\Models\Attachment;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\TriageResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| TC-GDPR-01 — retention purge (NFR-4)
|--------------------------------------------------------------------------
|
| The privacy page states a number of days. This is the test that the number
| means something.
|
*/

uses(RefreshDatabase::class);

it('deletes tickets past the retention window, attachments and all (TC-GDPR-01, NFR-4)', function () {
    Storage::fake();
    Config::set('triagedesk.retention_days', 365);

    $old = Ticket::factory()->create(['created_at' => now()->subDays(400), 'closed_at' => now()->subDays(399)]);
    $recent = Ticket::factory()->create(['created_at' => now()->subDays(10)]);

    $message = Message::factory()->for($old)->create();
    $path = UploadedFile::fake()->create('statement.pdf')->store('attachments');
    Attachment::factory()->for($message)->create(['path' => $path]);
    TriageResult::factory()->for($old)->create();
    ActivityLog::factory()->for($old)->create();

    Artisan::call('tickets:purge');

    expect(Ticket::query()->pluck('id')->all())->toBe([$recent->id])
        // The children cascade, and the binary — which no foreign key reaches —
        // is gone from the disk too.
        ->and(Message::query()->count())->toBe(0)
        ->and(Attachment::query()->count())->toBe(0)
        ->and(Storage::exists($path))->toBeFalse();
});

it('keeps the AI ledger a purge cannot identify anyone from (NFR-4, FR-5.3)', function () {
    Config::set('triagedesk.retention_days', 30);

    $ticket = Ticket::factory()->create(['created_at' => now()->subDays(90)]);
    $call = AiCall::factory()->create(['created_at' => now()->subDays(90)]);
    TriageResult::factory()->for($ticket)->create(['ai_call_id' => $call->id]);

    Artisan::call('tickets:purge');

    // ai_calls carry no ticket id and no message text (§6.4), so the cost
    // history outlives the conversations it was spent on.
    expect(Ticket::query()->count())->toBe(0)
        ->and(TriageResult::query()->count())->toBe(0)
        ->and(AiCall::query()->count())->toBe(1);
});

it('purges an open ticket too, and says so (NFR-4)', function () {
    Config::set('triagedesk.retention_days', 30);

    Ticket::factory()->create(['created_at' => now()->subDays(60), 'closed_at' => null]);

    Artisan::call('tickets:purge');

    // A retention promise with an invisible exception is not a promise; the
    // warning is how an operator learns the window is too short for them.
    expect(Ticket::query()->count())->toBe(0)
        ->and(Artisan::output())->toContain('had not been closed');
});

it('honours a window given on the command line (NFR-4)', function () {
    Config::set('triagedesk.retention_days', 365);

    Ticket::factory()->create(['created_at' => now()->subDays(60)]);

    Artisan::call('tickets:purge', ['--days' => 30]);

    expect(Ticket::query()->count())->toBe(0);
});

it('changes nothing on a dry run (NFR-4)', function () {
    Ticket::factory()->create(['created_at' => now()->subDays(400)]);

    Artisan::call('tickets:purge', ['--dry-run' => true]);

    expect(Ticket::query()->count())->toBe(1);
});

it('refuses a zero-day window rather than deleting everything (NFR-4)', function () {
    Ticket::factory()->create();

    expect(Artisan::call('tickets:purge', ['--days' => 0]))->toBe(1)
        ->and(Ticket::query()->count())->toBe(1);
});

it('leaves a sent draft attributable after its ticket ages out (invariant #1)', function () {
    Config::set('triagedesk.retention_days', 30);

    $ticket = Ticket::factory()->create(['created_at' => now()->subDays(60)]);
    ReplyDraft::factory()->for($ticket)->create(['sent_text' => 'sent', 'sent_by' => User::factory()]);

    // The draft cascades with the ticket; the restrictOnDelete on sent_by must
    // not turn a routine purge into a failed job.
    Artisan::call('tickets:purge');

    expect(ReplyDraft::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(1);
});
