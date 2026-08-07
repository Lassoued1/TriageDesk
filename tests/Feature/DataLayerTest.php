<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Enums\Sentiment;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Attachment;
use App\Models\CannedResponse;
use App\Models\Category;
use App\Models\DraftCitation;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Setting;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| Sprint 1 task 1.1 — data layer (SPECIFICATION.md §6.4)
|--------------------------------------------------------------------------
|
| Entry criteria for all feature testing: migrations + factories exist for
| the entities involved (TEST_PLAN.md §10). These tests run against Postgres
| so jsonb columns and check constraints are exercised for real (§3.2).
|
*/

uses(RefreshDatabase::class);

it('persists every core entity through its factory (SPEC §6.4)', function () {
    $models = [
        User::factory()->create(),
        Category::factory()->create(),
        SlaPolicy::factory()->create(),
        Ticket::factory()->create(),
        Message::factory()->create(),
        Attachment::factory()->create(),
        CannedResponse::factory()->create(),
        ActivityLog::factory()->create(),
        Setting::factory()->create(),
        Article::factory()->create(),
        ReplyDraft::factory()->create(),
        DraftCitation::factory()->create(),
    ];

    foreach ($models as $model) {
        expect($model->exists)->toBeTrue()
            ->and($model->fresh())->not->toBeNull();
    }
});

it('uses ULID primary keys on all core tables (SPEC §6.4)', function () {
    $ticket = Ticket::factory()->create();
    $message = Message::factory()->for($ticket)->create();
    $user = User::factory()->create();

    expect(Str::isUlid($ticket->id))->toBeTrue()
        ->and(Str::isUlid($message->id))->toBeTrue()
        ->and(Str::isUlid($user->id))->toBeTrue();
});

it('casts status, priority, sentiment, kind and role to backed enums (SPEC §6.4)', function () {
    $ticket = Ticket::factory()->triaged()->create()->fresh();
    $note = Message::factory()->internalNote()->create()->fresh();
    $admin = User::factory()->admin()->create()->fresh();

    expect($ticket->status)->toBeInstanceOf(TicketStatus::class)
        ->and($ticket->priority)->toBeInstanceOf(TicketPriority::class)
        ->and($ticket->sentiment)->toBeInstanceOf(Sentiment::class)
        ->and($note->kind)->toBe(MessageKind::InternalNote)
        ->and($admin->role)->toBe(UserRole::Admin);
});

it('rejects an invalid ticket status at the database level (SPEC §6.4)', function () {
    DB::table('tickets')->insert([
        'id' => (string) Str::ulid(),
        'subject' => 'Broken status',
        'status' => 'not-a-status',
        'requester_name' => 'Anna Muster',
        'requester_email' => 'anna@example.com',
    ]);
})->throws(QueryException::class);

it('refuses a sent reply draft with no approver, at the database level (invariant #1, FR-4.5)', function () {
    // The HITL rule is a check constraint, not just application code: even a raw
    // INSERT cannot record customer-facing text without the user who approved it.
    // The behaviour-level assertion is TC-DRA-06, with the send flow.
    DB::table('reply_drafts')->insert([
        'id' => (string) Str::ulid(),
        'ticket_id' => Ticket::factory()->create()->id,
        'draft_text' => 'Hello, here is your refund.',
        'sent_text' => 'Hello, here is your refund.',
        'sent_by' => null,
    ]);
})->throws(QueryException::class);

it('cascades ticket deletion to messages and attachments (SPEC §6.4, NFR-4 groundwork)', function () {
    $ticket = Ticket::factory()->create();
    $message = Message::factory()->for($ticket)->create();
    Attachment::factory()->for($message)->count(2)->create();
    ActivityLog::factory()->for($ticket)->create();

    $ticket->delete();

    expect(Message::query()->count())->toBe(0)
        ->and(Attachment::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('keeps the ticket but clears its category when the category is deleted (SPEC §6.4)', function () {
    $ticket = Ticket::factory()->triaged()->create();

    $ticket->category?->delete();

    expect($ticket->fresh())->not->toBeNull()
        ->and($ticket->fresh()?->category_id)->toBeNull();
});

it('round-trips jsonb payloads on activity_log and settings (SPEC §6.4)', function () {
    $log = ActivityLog::factory()->create([
        'payload' => ['from' => 'new', 'to' => 'open', 'nested' => ['a' => 1]],
    ]);
    $setting = Setting::factory()->create([
        'key' => 'ai.confidence_threshold',
        'value' => ['threshold' => 0.7],
    ]);

    // toEqual, not toBe: jsonb does not preserve key insertion order, so the
    // round-trip is asserted on content (==), not on ordering (===).
    expect($log->fresh()?->payload)->toEqual(['from' => 'new', 'to' => 'open', 'nested' => ['a' => 1]])
        ->and($setting->fresh()?->value)->toEqual(['threshold' => 0.7]);
});
