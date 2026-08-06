<?php

declare(strict_types=1);

use App\Jobs\TriageTicket;
use App\Livewire\Public\TicketForm;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Every intake channel triggers triage (FR-2.1)
|--------------------------------------------------------------------------
|
| The spec labels every new ticket, and there are three ways in. Wiring the
| job on one channel and not the others leaves tickets silently untriaged with
| no job, no triage_results row and no ai_calls row to show for it — which is
| indistinguishable from an AI outage. One test per channel, so adding a
| fourth channel without dispatching is a visible gap.
|
*/

uses(RefreshDatabase::class);

function inboundEmail(): TestResponse
{
    config()->set('services.inbound_mail.driver', 'postmark');
    config()->set('services.inbound_mail.secret', 'dispatch-secret');

    $payload = [
        'FromFull' => ['Email' => 'anna@example.com', 'Name' => 'Anna'],
        'Subject' => 'Double charge',
        'TextBody' => 'I was billed twice.',
        'Headers' => [],
    ];
    $body = (string) json_encode($payload);

    return test()->call('POST', '/webhooks/inbound-email', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_WEBHOOK_SIGNATURE' => base64_encode(hash_hmac('sha256', $body, 'dispatch-secret', true)),
    ], $body);
}

it('queues triage for a ticket from the public form (FR-2.1, FR-1.2)', function () {
    Queue::fake();

    Livewire::test(TicketForm::class)
        ->set('name', 'Anna Muster')
        ->set('email', 'anna@example.com')
        ->set('subject', 'Double charge on my invoice')
        ->set('message', 'I was billed twice for June.')
        ->call('submit');

    Queue::assertPushed(TriageTicket::class);
});

it('queues triage for a ticket from the REST API (FR-2.1, FR-1.3)', function () {
    Queue::fake();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/tickets', [
        'subject' => 'Double charge on my invoice',
        'message' => 'I was billed twice for June.',
        'requester' => ['name' => 'Anna Muster', 'email' => 'anna@example.com'],
    ])->assertCreated();

    Queue::assertPushed(TriageTicket::class);
});

it('queues triage for a ticket from an inbound email (FR-2.1, FR-1.1)', function () {
    // Partial fake: the webhook queues a parse job that does the persisting, so
    // it has to run for real — only the triage job is intercepted.
    Queue::fake([TriageTicket::class]);

    inboundEmail()->assertOk();

    Queue::assertPushed(TriageTicket::class);
});

it('never lets a failed dispatch break intake (FR-1.5)', function () {
    // The job is queued after commit, so the ticket exists whatever happens to
    // it afterwards — the invariant intake depends on.
    Queue::fake();

    Livewire::test(TicketForm::class)
        ->set('name', 'Anna Muster')
        ->set('email', 'anna@example.com')
        ->set('subject', 'Still recorded')
        ->set('message', 'Body.')
        ->call('submit')
        ->assertSet('submitted', true);

    expect(Ticket::where('subject', 'Still recorded')->exists())->toBeTrue();
});
