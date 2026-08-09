<?php

declare(strict_types=1);

namespace App\Support\Metrics;

use Carbon\CarbonInterface;

/**
 * The reporting window shared by the dashboards (FR-5.1–5.3) and the CSV export
 * (FR-5.4) — one definition, so a "30 d" file and a "30 d" screen cover the
 * same days.
 */
final class MetricWindow
{
    /** @var list<int> */
    public const OPTIONS = [7, 30, 90];

    public const DEFAULT = 30;

    /**
     * A window the metrics are prepared to answer for, or the default.
     *
     * Whitelisted rather than clamped: the choices are buttons on a screen and
     * parameters in a saved URL, and an arbitrary day count would quietly become
     * an unbounded aggregate over the whole table.
     */
    public static function days(mixed $requested): int
    {
        return in_array($requested, self::OPTIONS, true) ? $requested : self::DEFAULT;
    }

    /**
     * Inclusive of today: a 7-day window is today plus the six before it, so the
     * chart has seven bars rather than eight.
     */
    public static function since(int $days): CarbonInterface
    {
        return now()->subDays($days - 1)->startOfDay();
    }
}
