<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Jobs\TriageTicket;
use App\Livewire\Public\TicketForm;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Public ticket form — end-to-end (FR-1.2 / FR-1.7)
|--------------------------------------------------------------------------
|
| The un-authenticated intake channel: a valid submission opens a ticket +
| customer message; a tripped honeypot and per-IP rate limiting drop abuse
| (TC-INT-03). Runs on Postgres (RefreshDatabase).
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    // These tests are about intake alone. Triage is queued here just as it is
    // in production (a worker, not the request); that it fires on this channel
    // is asserted by TriageDispatchTest.
    Queue::fake([TriageTicket::class]);
});

it('renders the public ticket form (FR-1.2)', function () {
    $this->get('/contact')
        ->assertOk()
        ->assertSeeLivewire(TicketForm::class);
});

it('creates a ticket and customer message from a valid submission (TC-INT-03, FR-1.2)', function () {
    Livewire::test(TicketForm::class)
        ->set('name', 'Anna Muster')
        ->set('email', 'anna@example.com')
        ->set('subject', 'Cannot download my invoice')
        ->set('message', 'The download button does nothing.')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('submitted', true);

    $ticket = Ticket::sole();
    expect($ticket->subject)->toBe('Cannot download my invoice')
        ->and($ticket->status)->toBe(TicketStatus::New)
        ->and($ticket->requester_name)->toBe('Anna Muster')
        ->and($ticket->requester_email)->toBe('anna@example.com')
        ->and($ticket->priority)->toBeNull()
        ->and($ticket->needs_manual_triage)->toBeFalse();

    $message = $ticket->messages()->sole();
    expect($message->kind)->toBe(MessageKind::Customer)
        ->and($message->author_id)->toBeNull()
        ->and($message->from_email)->toBe('anna@example.com')
        ->and($message->body_text)->toContain('download button');
});

it('validates that all fields are required (FR-1.2)', function () {
    Livewire::test(TicketForm::class)
        ->call('submit')
        ->assertHasErrors(['name', 'email', 'subject', 'message']);

    expect(Ticket::count())->toBe(0);
});

it('rejects a malformed email address (FR-1.2)', function () {
    Livewire::test(TicketForm::class)
        ->set('name', 'Anna')
        ->set('email', 'not-an-email')
        ->set('subject', 'Hi')
        ->set('message', 'Help please.')
        ->call('submit')
        ->assertHasErrors('email');

    expect(Ticket::count())->toBe(0);
});

it('silently drops a submission that trips the honeypot (TC-INT-03, FR-1.7)', function () {
    Livewire::test(TicketForm::class)
        ->set('name', 'Spam Bot')
        ->set('email', 'bot@example.com')
        ->set('subject', 'Cheap stuff')
        ->set('message', 'Buy now!')
        ->set('website', 'http://spam.example')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('submitted', true);

    expect(Ticket::count())->toBe(0);
});

it('rate-limits repeated submissions from the same IP (TC-INT-03, FR-1.7)', function () {
    foreach (range(1, 5) as $i) {
        Livewire::test(TicketForm::class)
            ->set('name', 'Anna')
            ->set('email', 'anna@example.com')
            ->set('subject', "Issue {$i}")
            ->set('message', 'Please help.')
            ->call('submit')
            ->assertHasNoErrors();
    }

    expect(Ticket::count())->toBe(5);

    Livewire::test(TicketForm::class)
        ->set('name', 'Anna')
        ->set('email', 'anna@example.com')
        ->set('subject', 'One too many')
        ->set('message', 'Please help.')
        ->call('submit')
        ->assertHasErrors('email');

    expect(Ticket::count())->toBe(5);
});
