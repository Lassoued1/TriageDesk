<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Jobs\TriageTicket;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

/*
|--------------------------------------------------------------------------
| REST intake endpoint — POST /api/v1/tickets (FR-1.3 / FR-1.7)
|--------------------------------------------------------------------------
|
| The authenticated intake channel: a Sanctum-token client opens a ticket +
| customer message; the response follows the 201 contract and errors follow the
| { error: { code, message } } envelope (§6.5). Covers TC-INT-04. Runs on
| Postgres (RefreshDatabase).
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    // These tests are about intake alone. Triage is queued here just as it is
    // in production (a worker, not the request); that it fires on this channel
    // is asserted by TriageDispatchTest.
    Queue::fake([TriageTicket::class]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function validTicketPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'subject' => 'Double charge on June invoice',
        'message' => 'Hello, I was charged twice on my last invoice.',
        'requester' => ['name' => 'Anna Muster', 'email' => 'anna@example.com'],
    ], $overrides);
}

it('creates a ticket via the API with a valid token (TC-INT-04, FR-1.3)', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->postJson('/api/v1/tickets', validTicketPayload());

    $response->assertCreated()
        ->assertJsonStructure(['id', 'status', 'url'])
        ->assertJsonPath('status', 'new');

    $ticket = Ticket::sole();
    expect($ticket->subject)->toBe('Double charge on June invoice')
        ->and($ticket->status)->toBe(TicketStatus::New)
        ->and($ticket->requester_name)->toBe('Anna Muster')
        ->and($ticket->requester_email)->toBe('anna@example.com')
        ->and($ticket->priority)->toBeNull()
        ->and($ticket->needs_manual_triage)->toBeFalse();

    $response->assertJsonPath('id', $ticket->id)
        ->assertJsonPath('url', url('/tickets/'.$ticket->id));

    $message = $ticket->messages()->sole();
    expect($message->kind)->toBe(MessageKind::Customer)
        ->and($message->author_id)->toBeNull()
        ->and($message->from_email)->toBe('anna@example.com')
        ->and($message->body_text)->toContain('charged twice');
});

it('rejects an unauthenticated request with 401 and the error envelope (TC-INT-04, FR-1.3)', function () {
    $this->postJson('/api/v1/tickets', validTicketPayload())
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');

    expect(Ticket::count())->toBe(0);
});

it('validates the payload with 422 and the error envelope (TC-INT-04, FR-1.3)', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/tickets', [
        'subject' => '',
        'requester' => ['email' => 'not-an-email'],
    ])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');

    expect(Ticket::count())->toBe(0);
});

it('rate-limits the endpoint with 429 and the error envelope (FR-1.7)', function () {
    RateLimiter::for('api', fn () => Limit::perMinute(2));
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/tickets', validTicketPayload())->assertCreated();
    $this->postJson('/api/v1/tickets', validTicketPayload())->assertCreated();

    $this->postJson('/api/v1/tickets', validTicketPayload())
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'too_many_requests');
});
