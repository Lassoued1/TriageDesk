<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Intake\Contracts\InboundMailDriver;
use App\Intake\InboundEmailIntake;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Parses and persists an inbound email off the request cycle so the webhook
 * can fast-ack (SPECIFICATION.md §6.5). The raw provider payload is carried on
 * the job; parsing is re-done here through the configured driver.
 */
final class ProcessInboundEmail implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public array $payload) {}

    public function handle(InboundMailDriver $driver, InboundEmailIntake $intake): void
    {
        $intake->record($driver->parse($this->payload));
    }
}
