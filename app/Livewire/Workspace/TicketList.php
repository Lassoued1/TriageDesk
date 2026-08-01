<?php

declare(strict_types=1);

namespace App\Livewire\Workspace;

use App\Enums\TicketPriority;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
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
        $query = Ticket::query()->with(['category', 'assignee'])->latest();

        if ($this->category !== '') {
            $query->where('category_id', $this->category);
        }

        if ($this->priority !== '') {
            $query->where('priority', $this->priority);
        }

        if ($this->assignee !== '') {
            $query->where('assignee_id', $this->assignee);
        }

        if ($this->language !== '') {
            $query->where('language', $this->language);
        }

        return view('livewire.workspace.ticket-list', [
            'tickets' => $query->get(),
            'categories' => Category::query()->orderBy('name')->get(),
            'agents' => User::query()
                ->whereIn('role', [UserRole::Admin->value, UserRole::Agent->value])
                ->orderBy('name')
                ->get(),
            'priorities' => TicketPriority::cases(),
            'languages' => ['en', 'fr'],
        ]);
    }
}
