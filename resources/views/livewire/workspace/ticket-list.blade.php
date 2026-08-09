<div>
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-semibold tracking-tight">{{ __('workspace.list.title') }}</h1>
        <a href="{{ route('board') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">
            {{ __('workspace.nav.board') }}
        </a>
    </div>

    {{-- Filters (combine with AND) --}}
    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <label class="block">
            <span class="mb-1 block text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('workspace.filters.category') }}</span>
            <select wire:model.live="category" class="block w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950">
                <option value="">{{ __('workspace.filters.all') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('workspace.filters.priority') }}</span>
            <select wire:model.live="priority" class="block w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950">
                <option value="">{{ __('workspace.filters.all') }}</option>
                @foreach ($priorities as $priorityCase)
                    <option value="{{ $priorityCase->value }}">{{ __('workspace.priority.'.$priorityCase->value) }}</option>
                @endforeach
            </select>
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('workspace.filters.assignee') }}</span>
            <select wire:model.live="assignee" class="block w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950">
                <option value="">{{ __('workspace.filters.all') }}</option>
                @foreach ($agents as $agent)
                    <option value="{{ $agent->id }}">{{ $agent->name }}</option>
                @endforeach
            </select>
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('workspace.filters.language') }}</span>
            <select wire:model.live="language" class="block w-full rounded-md border border-gray-300 px-2 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950">
                <option value="">{{ __('workspace.filters.all') }}</option>
                @foreach ($languages as $lang)
                    <option value="{{ $lang }}">{{ __('workspace.language.'.$lang) }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <div class="mb-3 flex items-center gap-4">
        <button wire:click="resetFilters" type="button" class="text-xs font-medium text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200">
            {{ __('workspace.list.reset') }}
        </button>
        {{-- Exports exactly the rows below, filters included (FR-5.4). --}}
        <a href="{{ $exportUrl }}" class="text-xs font-medium text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200">
            {{ __('workspace.list.export') }}
        </a>
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-800">
            <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-900 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-2 font-medium">{{ __('workspace.columns.subject') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('workspace.columns.requester') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('workspace.columns.status') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('workspace.columns.priority') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('workspace.columns.sla') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('workspace.columns.category') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('workspace.columns.assignee') }}</th>
                    <th class="px-3 py-2 font-medium">{{ __('workspace.columns.language') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
                @forelse ($tickets as $ticket)
                    <tr wire:key="row-{{ $ticket->id }}">
                        <td class="max-w-xs truncate px-3 py-2 font-medium">
                            <a href="{{ route('tickets.show', $ticket) }}" class="text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">{{ $ticket->subject }}</a>
                        </td>
                        <td class="px-3 py-2 text-gray-600 dark:text-gray-400">{{ $ticket->requester_name }}</td>
                        <td class="px-3 py-2">{{ __('workspace.status.'.$ticket->status->value) }}</td>
                        <td class="px-3 py-2">{{ $ticket->priority ? __('workspace.priority.'.$ticket->priority->value) : '—' }}</td>
                        <td class="px-3 py-2"><x-sla-badge :ticket="$ticket" /></td>
                        <td class="px-3 py-2">{{ $ticket->category?->name ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $ticket->assignee?->name ?? __('workspace.filters.unassigned') }}</td>
                        <td class="px-3 py-2 uppercase">{{ $ticket->language ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-3 py-10 text-center text-sm text-gray-400 dark:text-gray-600">
                            {{ __('workspace.list.empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
