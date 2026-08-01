<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

/*
|--------------------------------------------------------------------------
| Inbound-email threading — end-to-end (FR-1.4)
|--------------------------------------------------------------------------
|
| A reply is appended to its existing ticket instead of opening a duplicate,
| matched first by Message-ID/References headers (TC-INT-05) and, failing that,
| by a normalized subject token scoped to the requester (TC-INT-06). No match
| opens a new ticket. Runs on Postgres (RefreshDatabase); the queue is sync in
| tests, so the queued parse/persist runs inline.
|
*/

uses(RefreshDatabase::class);

const THREAD_SECRET = 'thread-secret';

beforeEach(function () {
    config()->set('services.inbound_mail.driver', 'postmark');
    config()->set('services.inbound_mail.secret', THREAD_SECRET);
});

/**
 * @param  array<string, mixed>  $payload
 */
function postInboundPayload(array $payload): TestResponse
{
    $body = (string) json_encode($payload);
    $signature = base64_encode(hash_hmac('sha256', $body, THREAD_SECRET, true));

    // Headers go through the $server array (HTTP_* keys): the low-level call()
    // helper does not apply withHeaders() defaults, so a custom header set that
    // way never reaches the request.
    return test()->call('POST', '/webhooks/inbound-email', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
    ], $body);
}

it('threads a reply onto the existing ticket via References and reopens it (TC-INT-05, FR-1.4)', function () {
    $ticket = Ticket::factory()->create([
        'status' => TicketStatus::Waiting,
        'requester_email' => 'anna@example.com',
        'subject' => 'Double charge on my June invoice',
    ]);
    Message::factory()->agentReply()->create([
        'ticket_id' => $ticket->id,
        'message_id_header' => '<m1@triagedesk>',
    ]);

    postInboundPayload([
        'FromFull' => ['Email' => 'anna@example.com', 'Name' => 'Anna'],
        'Subject' => 'Re: Double charge on my June invoice',
        'TextBody' => 'Any update on this?',
        'Headers' => [
            ['Name' => 'Message-ID', 'Value' => '<m2@example.com>'],
            ['Name' => 'References', 'Value' => '<m1@triagedesk>'],
        ],
    ])->assertOk();

    expect(Ticket::count())->toBe(1);

    $ticket->refresh();
    expect($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->messages()->count())->toBe(2);

    $reply = $ticket->messages()->where('from_email', 'anna@example.com')->sole();
    expect($reply->body_text)->toContain('Any update on this?')
        ->and($reply->kind)->toBe(MessageKind::Customer);
});

it('threads via the subject token when no threading headers are present (TC-INT-06, FR-1.4)', function () {
    $ticket = Ticket::factory()->create([
        'status' => TicketStatus::Waiting,
        'requester_email' => 'bob@example.com',
        'subject' => 'Cannot reset my password',
    ]);

    postInboundPayload([
        'FromFull' => ['Email' => 'bob@example.com', 'Name' => 'Bob'],
        'Subject' => 'Re: Cannot reset my password',
        'TextBody' => 'Still stuck.',
        'Headers' => [],
    ])->assertOk();

    // The factory ticket starts with no message, so after threading the reply
    // it holds exactly one — and no duplicate ticket was opened.
    expect(Ticket::count())->toBe(1)
        ->and($ticket->fresh()->messages()->count())->toBe(1)
        ->and($ticket->fresh()->status)->toBe(TicketStatus::Open)
        ->and($ticket->messages()->sole()->body_text)->toContain('Still stuck.');
});

it('opens a new ticket when nothing matches (TC-INT-06, FR-1.4)', function () {
    Ticket::factory()->create([
        'requester_email' => 'carol@example.com',
        'subject' => 'Invoice question',
    ]);

    postInboundPayload([
        'FromFull' => ['Email' => 'carol@example.com', 'Name' => 'Carol'],
        'Subject' => 'A completely different problem',
        'TextBody' => 'New issue here.',
        'Headers' => [],
    ])->assertOk();

    expect(Ticket::count())->toBe(2);
});

it('does not thread a same-subject email from a different sender (FR-1.4)', function () {
    Ticket::factory()->create([
        'status' => TicketStatus::Waiting,
        'requester_email' => 'dave@example.com',
        'subject' => 'Login issue',
    ]);

    postInboundPayload([
        'FromFull' => ['Email' => 'someone-else@example.com', 'Name' => 'Mallory'],
        'Subject' => 'Re: Login issue',
        'TextBody' => 'Me too.',
        'Headers' => [],
    ])->assertOk();

    expect(Ticket::count())->toBe(2);
});

it('does not thread onto a closed ticket via the subject token alone (FR-1.4)', function () {
    Ticket::factory()->create([
        'status' => TicketStatus::Closed,
        'requester_email' => 'erin@example.com',
        'subject' => 'Old problem',
    ]);

    postInboundPayload([
        'FromFull' => ['Email' => 'erin@example.com', 'Name' => 'Erin'],
        'Subject' => 'Re: Old problem',
        'TextBody' => 'It is back.',
        'Headers' => [],
    ])->assertOk();

    expect(Ticket::count())->toBe(2);
});
