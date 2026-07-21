<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * FR-6.3 — the UI ships in English and French, maintained together.
 */
enum Locale: string
{
    use HasValues;

    case English = 'en';
    case French = 'fr';
}
