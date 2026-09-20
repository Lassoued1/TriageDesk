<?php

declare(strict_types=1);

namespace App\Livewire\Workspace;

use App\Enums\Capability;
use App\Enums\TicketPriority;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * S5 manual triage queue (FR-1.5 / FR-2.3): every ticket the AI could not label
 * with enough confidence — provider outages, refusals, invalid output, or a
 * minimum field confidence below the threshold.
 *
 * Each row explains *why* it is here (the latest triage_results outcome) and,
 * for a low-confidence run, shows the model's suggestion with the weak fields
 * highlighted, pre-selected so accepting it is one click. Applying the labels
 * clears the flag and is audited like any other ticket mutation (FR-3.5).
 */
#[Layout('components.layouts.app')]
final class ManualTriageQueue extends Component
{
    use AuthorizesRequests;

    /**
     * Per-ticket form state, keyed by ticket id: ['category' => id, 'priority' => value].
     *
     * @var array<string, array<string, string>>
     */
    public array $labels = [];

    public function mount(): void
    {
        $this->authorize(Capability::ViewTickets->value);
    }

    /**
     * Apply the human's labels and take the ticket out of the queue.
     */
    public function applyLabels(string $ticketId): void
    {
        $this->authorize(Capability::ChangeStatusOrAssign->value);

        $ticket = Ticket::find($ticketId);

        if ($ticket === null) {
            return;
        }

        $categoryId = $this->labels[$ticketId]['category'] ?? '';
        $priority = TicketPriority::tryFrom($this->labels[$ticketId]['priority'] ?? '');

        // A category and a priority are what triage exists to decide; without
        // both, the ticket stays in the queue rather than leaving half-labelled.
        if ($categoryId === '' || $priority === null) {
            $this->addError('labels.'.$ticketId, __('workspace.triage_queue.incomplete'));

            return;
        }

        $actor = $this->actor();

        DB::transaction(function () use ($ticket, $categoryId, $priority, $actor): void {
            $ticket->update([
                'category_id' => $categoryId,
                'priority' => $priority,
                'needs_manual_triage' => false,
            ]);

            $ticket->activities()->create([
                'user_id' => $actor->id,
                'event' => 'manually_triaged',
                'payload' => ['category_id' => $categoryId, 'priority' => $priority->value],
            ]);
        });

        unset($this->labels[$ticketId]);
    }

    public function render(): View
    {
        $tickets = Ticket::query()
            ->where('needs_manual_triage', true)
            ->with(['latestTriageResult', 'category'])
            ->oldest()
            ->get();

        // Pre-fill each row with the model's suggestion where there is one, so
        // an agent reviewing a low-confidence run can simply confirm it.
        foreach ($tickets as $ticket) {
            if (isset($this->labels[$ticket->id])) {
                continue;
            }

            $suggestion = $ticket->latestTriageResult;

            $this->labels[$ticket->id] = [
                'category' => (string) ($ticket->category_id
                    ?? Category::where('slug', $suggestion?->category_value)->value('id')
                    ?? ''),
                'priority' => (string) ($ticket->priority->value ?? $suggestion->priority_value ?? ''),
            ];
        }

        return view('livewire.workspace.manual-triage-queue', [
            'tickets' => $tickets,
            'categories' => Category::query()->where('active', true)->orderBy('name')->get(),
            'priorities' => TicketPriority::cases(),
            'threshold' => (float) config('ai.confidence_threshold'),
        ])
            ->title(__('workspace.triage_queue.title'));
    }

    private function actor(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
