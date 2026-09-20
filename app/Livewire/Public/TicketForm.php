<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Jobs\TriageTicket;
use App\Models\Ticket;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * S9 public ticket form (FR-1.2): the un-authenticated intake channel. A
 * submission opens a new ticket + first customer message, exactly like inbound
 * email and never depending on the AI (invariant #2, FR-1.5) — it lands as
 * `new` for triage to pick up later.
 *
 * Abuse protection (FR-1.7): a hidden honeypot field silently drops bot posts,
 * and submissions are rate-limited per IP.
 */
#[Layout('components.layouts.guest')]
final class TicketForm extends Component
{
    private const MAX_ATTEMPTS = 5;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|string|email|max:255')]
    public string $email = '';

    #[Validate('required|string|max:255')]
    public string $subject = '';

    #[Validate('required|string|max:5000')]
    public string $message = '';

    /** Honeypot — must stay empty; only bots fill it. Intentionally not validated. */
    public string $website = '';

    public bool $submitted = false;

    public function submit(): void
    {
        $this->validate();

        // Honeypot tripped: acknowledge success but persist nothing (FR-1.7).
        if (filled($this->website)) {
            $this->submitted = true;

            return;
        }

        $this->ensureIsNotRateLimited();
        RateLimiter::hit($this->throttleKey());

        DB::transaction(function (): void {
            $ticket = Ticket::create([
                'subject' => $this->subject,
                'status' => TicketStatus::New,
                'requester_name' => $this->name,
                'requester_email' => $this->email,
            ]);

            $ticket->messages()->create([
                'kind' => MessageKind::Customer,
                'author_id' => null,
                'from_email' => $this->email,
                'body_text' => $this->message,
            ]);

            // Triage every new ticket whatever the channel (FR-2.1); queued
            // after commit so intake never depends on the AI (FR-1.5).
            TriageTicket::dispatch($ticket->id)->afterCommit();
        });

        $this->submitted = true;
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        throw ValidationException::withMessages([
            'email' => __('contact.throttle', [
                'seconds' => RateLimiter::availableIn($this->throttleKey()),
            ]),
        ]);
    }

    private function throttleKey(): string
    {
        return 'public-ticket-form|'.(request()->ip() ?? 'unknown');
    }

    public function render(): View
    {
        return view('livewire.public.ticket-form')->title(__('contact.heading'));
    }
}
