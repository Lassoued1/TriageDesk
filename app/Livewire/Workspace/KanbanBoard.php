<?php

declare(strict_types=1);

namespace App\Livewire\Workspace;

use App\Enums\Capability;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TicketWorkflow;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * S2 Kanban board (FR-3.1): tickets grouped into status columns; dropping a card
 * on another column transitions its status. Viewing needs ViewTickets (guests
 * included); moving a ticket needs ChangeStatusOrAssign (§6.7) — enforced here
 * server-side, independently of the UI hiding the drag handles.
 */
#[Layout('components.layouts.app')]
final class KanbanBoard extends Component
{
    use AuthorizesRequests;

    public function moveTicket(string $ticketId, string $status): void
    {
        $this->authorize(Capability::ChangeStatusOrAssign->value);

        $target = TicketStatus::tryFrom($status);

        if ($target === null) {
            return;
        }

        $actor = auth()->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        app(TicketWorkflow::class)->transition(Ticket::findOrFail($ticketId), $target, $actor);
    }

    public function render(): View
    {
        /** @var Collection<string, Collection<int, Ticket>> $columns */
        $columns = Ticket::query()
            ->latest()
            ->get()
            ->groupBy(fn (Ticket $ticket): string => $ticket->status->value);

        return view('livewire.workspace.kanban-board', [
            'statuses' => TicketStatus::cases(),
            'columns' => $columns,
        ])
            ->title(__('workspace.board.title'));
    }
}
