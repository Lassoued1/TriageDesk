<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\SlaState;
use App\Enums\TicketPriority;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * First-response SLA arithmetic (FR-3.3).
 *
 * The deadline is measured from when the ticket arrived, never from when it was
 * triaged. Anchoring it to triage time would let a slow or re-run triage push
 * the deadline out, so a ticket that sat unlabelled for a day would look
 * healthy the moment it was finally classified — the opposite of what the
 * metric is for.
 */
final class SlaClock
{
    /**
     * The first-response deadline for a priority, or null when no policy
     * defines one (FR-6.2 leaves the set admin-configurable, including empty).
     */
    public function dueAt(?TicketPriority $priority, CarbonInterface $openedAt): ?Carbon
    {
        if ($priority === null) {
            return null;
        }

        $minutes = $this->targets()[$priority->value] ?? null;

        // instance() both converts to the type the ticket column holds and
        // copies, so the caller's own date is never mutated.
        return $minutes === null ? null : Carbon::instance($openedAt)->addMinutes($minutes);
    }

    /**
     * Recompute a ticket's deadline in place, without saving.
     *
     * Does nothing once the ticket has been answered: the first response stops
     * the clock, and a later priority change must not resurrect it.
     */
    public function refresh(Ticket $ticket): void
    {
        if ($ticket->first_response_at !== null) {
            return;
        }

        $ticket->sla_due_at = $this->dueAt($ticket->priority, $ticket->created_at ?? now());
    }

    public function stateOf(Ticket $ticket): SlaState
    {
        $due = $ticket->sla_due_at;

        if ($due === null) {
            return SlaState::Untracked;
        }

        if ($ticket->first_response_at !== null) {
            return $ticket->first_response_at->lessThanOrEqualTo($due) ? SlaState::Met : SlaState::Missed;
        }

        return now()->greaterThan($due) ? SlaState::Overdue : SlaState::Running;
    }

    /**
     * Read fresh every time, like Settings and for the same reason: a cached
     * target would go stale inside a long-running Horizon worker, which is
     * exactly where a retuned SLA has to take effect. Only writes reach this —
     * stateOf() reads columns already on the ticket, so rendering a board of
     * fifty tickets costs no queries at all.
     *
     * @return array<string, int> minutes keyed by priority value
     */
    private function targets(): array
    {
        $targets = [];

        foreach (SlaPolicy::query()->get() as $policy) {
            $targets[$policy->priority->value] = $policy->first_response_minutes;
        }

        return $targets;
    }
}
