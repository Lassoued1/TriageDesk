<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * How a triage run ended (SPECIFICATION.md §6.4, triage_results.outcome).
 * Only `applied` writes labels onto the ticket; every other outcome routes it
 * to the manual queue with no partial labels (FR-2.2 / FR-2.3).
 */
enum TriageOutcome: string
{
    use HasValues;

    case Applied = 'applied';
    case LowConfidence = 'low_confidence';
    case InvalidOutput = 'invalid_output';
    case Failed = 'failed';
}
