<?php

declare(strict_types=1);

namespace App\Intake\Contracts;

use App\Intake\InboundEmail;
use Illuminate\Http\Request;

/**
 * The provider seam (FR-1.1): swap Postmark/Mailgun/etc. without touching
 * intake. `verify` gates the request (FR-1.7); `parse` normalizes a decoded
 * payload into an InboundEmail.
 */
interface InboundMailDriver
{
    public function verify(Request $request): bool;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function parse(array $payload): InboundEmail;
}
