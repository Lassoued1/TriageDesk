<?php

declare(strict_types=1);

namespace App\Livewire\Workspace;

use App\Enums\TicketPriority;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TicketFilters;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * S3 ticket list (FR-3.1): a filterable table. Filters combine (AND) and are
 * reflected in the query string (#[Url]) so a filtered view is shareable.
 * SLA-state filtering lands with SLA tracking (FR-3.3).
 */
#[Layout('components.layouts.app')]
final class TicketList extends Component
{
    #[Url]
    public string $category = '';

    #[Url]
    public string $priority = '';

    #[Url]
    public string $assignee = '';

    #[Url]
    public string $language = '';

    public function resetFilters(): void
    {
        $this->reset(['category', 'priority', 'assignee', 'language']);
    }

    public function render(): View
    {
        $filters = new TicketFilters($this->category, $this->priority, $this->assignee, $this->language);

        return view('livewire.workspace.ticket-list', [
            'tickets' => $filters->apply(Ticket::query()->with(['category', 'assignee']))->latest()->get(),
            // The export link carries the filters rather than re-deriving them,
            // so the file can only ever be this table (FR-5.4).
            'exportUrl' => route('exports.tickets', $filters->toQuery()),
            'categories' => Category::query()->orderBy('name')->get(),
            'agents' => User::query()
                ->whereIn('role', [UserRole::Admin->value, UserRole::Agent->value])
                ->orderBy('name')
                ->get(),
            'priorities' => TicketPriority::cases(),
            'languages' => ['en', 'fr'],
        ])
            ->title(__('workspace.list.title'));
    }
}
