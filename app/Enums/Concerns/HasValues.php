<?php

declare(strict_types=1);

namespace App\Enums\Concerns;

trait HasValues
{
    /**
     * All backed values — used by migrations to mirror the enum as a
     * Postgres check constraint (SPECIFICATION.md §6.4).
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
