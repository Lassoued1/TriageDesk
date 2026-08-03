<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Outcome of a Claude call (SPECIFICATION.md §6.4, ai_calls.status). Mirrors the
 * gateway's error routing (§4.1): a clean structured response is `ok`; the rest
 * map to the domain exceptions the gateway raises.
 */
enum AiCallStatus: string
{
    use HasValues;

    case Ok = 'ok';
    case InvalidOutput = 'invalid_output';
    case Refusal = 'refusal';
    case Error = 'error';
}
