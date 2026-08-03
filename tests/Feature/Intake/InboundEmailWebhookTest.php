<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Jobs\TriageTicket;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
|--------------------------------------------------------------------------
| Inbound-email webhook — end-to-end (FR-1.1 / FR-1.7)
|--------------------------------------------------------------------------
|
| Runs on Postgres (RefreshDatabase). Queue is sync in the test env, so the
| queued parse/persist runs inline and we can assert the ticket end-to-end.
|
*/

uses(RefreshDatabase::class);

const INBOUND_SECRET = 'test-secret';

beforeEach(function () {
    config()->set('services.inbound_mail.driver', 'postmark');
    config()->set('services.inbound_mail.secret', INBOUND_SECRET);

    // These tests are about intake alone. Triage is queued here just as it is in
    // production (a worker, not the request); its own behaviour is covered by
    // TriageTicketTest and IntakeSurvivesAiOutageTest.
    Queue::fake([TriageTicket::class]);
});

/**
 * @return array{0: string, 1: string} [rawBody, signature]
 */
function signedBody(string $fixture): array
{
    $payload = json_decode((string) file_get_contents(base_path("tests/Fixtures/inbound/{$fixture}.json")), true);
    $body = (string) json_encode($payload);
    $signature = base64_encode(hash_hmac('sha256', $body, INBOUND_SECRET, true));

    return [$body, $signature];
}

function postInbound(string $body, ?string $signature): TestResponse
{
    // Headers go through the $server array (HTTP_* keys): the low-level call()
    // helper does not apply withHeaders() defaults, so a custom header set that
    // way never reaches the request.
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

    if ($signature !== null) {
        $server['HTTP_X_WEBHOOK_SIGNATURE'] = $signature;
    }

    return test()->call('POST', '/webhooks/inbound-email', [], [], [], $server, $body);
}

it('creates a ticket and customer message from a signed inbound email (FR-1.1)', function () {
    [$body, $signature] = signedBody('plain-text');

    postInbound($body, $signature)->assertOk();

    $ticket = Ticket::sole();
    expect($ticket->subject)->toBe('Double charge on my June invoice')
        ->and($ticket->requester_email)->toBe('anna.muster@example.com')
        ->and($ticket->requester_name)->toBe('Anna Muster')
        ->and($ticket->status)->toBe(TicketStatus::New);

    $message = $ticket->messages()->sole();
    expect($message->kind)->toBe(MessageKind::Customer)
        ->and($message->author_id)->toBeNull()
        ->and($message->from_email)->toBe('anna.muster@example.com')
        ->and($message->body_text)->toContain('charged twice')
        ->and($message->message_id_header)->toBe('<msg-anna-001@example.com>');
});

it('stores stripped text and the raw HTML for an HTML-only email (TC-INT-02, FR-1.1)', function () {
    [$body, $signature] = signedBody('html-only');

    postInbound($body, $signature)->assertOk();

    $message = Message::sole();
    expect($message->body_text)->toContain('cannot log in')
        ->and($message->body_text)->not->toContain('<strong>')
        ->and($message->body_html)->toContain('<strong>');
});

it('persists intake with no AI involvement — labels stay null (FR-1.5)', function () {
    [$body, $signature] = signedBody('french-accents');

    postInbound($body, $signature)->assertOk();

    $ticket = Ticket::sole();
    expect($ticket->status)->toBe(TicketStatus::New)
        ->and($ticket->priority)->toBeNull()
        ->and($ticket->category_id)->toBeNull()
        ->and($ticket->needs_manual_triage)->toBeFalse()
        ->and($ticket->messages()->sole()->body_text)->toContain('prélevée deux fois');
});

it('rejects a tampered webhook with 403 and persists nothing (TC-SEC-02, FR-1.7)', function () {
    Queue::fake();
    Log::spy();
    [$body, $signature] = signedBody('plain-text');

    postInbound($body.'tampered', $signature)->assertForbidden();

    expect(Ticket::count())->toBe(0);
    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->once();
});

it('rejects a webhook with no signature (TC-SEC-02, FR-1.7)', function () {
    [$body] = signedBody('plain-text');

    postInbound($body, null)->assertForbidden();

    expect(Ticket::count())->toBe(0);
});

it('rate-limits the inbound webhook (TC-SEC-03, FR-1.7)', function () {
    RateLimiter::for('inbound-email', fn () => Limit::perMinute(2));
    [$body, $signature] = signedBody('plain-text');

    postInbound($body, $signature)->assertOk();
    postInbound($body, $signature)->assertOk();
    postInbound($body, $signature)->assertStatus(429);
});

it('stores an inbound attachment on disk and in the thread (TC-INT-08, FR-1.6)', function () {
    Storage::fake();
    [$body, $signature] = signedBody('with-attachment');

    postInbound($body, $signature)->assertOk();

    $attachment = Message::sole()->attachments()->sole();

    expect($attachment->filename)->toBe('receipt.pdf')
        ->and($attachment->mime)->toBe('application/pdf')
        ->and($attachment->size_bytes)->toBe(strlen((string) base64_decode('JVBERi0xLjQK', true)));

    Storage::assertExists($attachment->path);
});

it('drops an attachment over the size cap but still records the ticket (TC-INT-08, FR-1.6)', function () {
    Storage::fake();
    config()->set('services.inbound_mail.max_attachment_bytes', 4);

    $payload = [
        'FromFull' => ['Email' => 'big@example.com', 'Name' => 'Big Sender'],
        'Subject' => 'Oversized attachment',
        'TextBody' => 'See attached.',
        'Headers' => [],
        'Attachments' => [[
            'Name' => 'big.bin',
            'ContentType' => 'application/octet-stream',
            'ContentLength' => 100,
            'Content' => base64_encode('well over the four byte cap'),
        ]],
    ];
    $body = (string) json_encode($payload);
    $signature = base64_encode(hash_hmac('sha256', $body, INBOUND_SECRET, true));

    postInbound($body, $signature)->assertOk();

    expect(Ticket::count())->toBe(1)
        ->and(Message::sole()->attachments()->count())->toBe(0);
});
