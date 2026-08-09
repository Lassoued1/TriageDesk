<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Where a ticket stands against its first-response target (FR-3.3).
 *
 * The distinction that matters is between the two ways of missing: `Overdue` is
 * live and actionable — nobody has answered yet and the clock has passed —
 * while `Missed` is history, an answer that arrived late. Showing them the same
 * way would bury the tickets an agent can still rescue.
 */
enum SlaState: string
{
    use HasValues;

    /** No priority yet, or no policy for it — nothing to count down. */
    case Untracked = 'untracked';

    /** Unanswered, still inside the target. */
    case Running = 'running';

    /** Unanswered and past the target: the one an agent should act on. */
    case Overdue = 'overdue';

    /** Answered within the target. */
    case Met = 'met';

    /** Answered, but after the target had passed. */
    case Missed = 'missed';

    /**
     * Whether the countdown is still running, i.e. worth showing a timer for.
     */
    public function isLive(): bool
    {
        return $this === self::Running || $this === self::Overdue;
    }

    /**
     * Whether the target was not honoured, live or historically.
     */
    public function isBreach(): bool
    {
        return $this === self::Overdue || $this === self::Missed;
    }
}
