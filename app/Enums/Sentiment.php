<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * FR-2.1 — customer sentiment, classified at triage time.
 */
enum Sentiment: string
{
    use HasValues;

    case Positive = 'positive';
    case Neutral = 'neutral';
    case Negative = 'negative';
}
