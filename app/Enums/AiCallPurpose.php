<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Why a Claude call was made (SPECIFICATION.md §6.4, ai_calls.purpose).
 */
enum AiCallPurpose: string
{
    use HasValues;

    case Triage = 'triage';
    case Draft = 'draft';
}
