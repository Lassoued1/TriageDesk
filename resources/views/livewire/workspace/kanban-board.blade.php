<div x-data="{ dragging: null }">
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-semibold tracking-tight">{{ __('workspace.board.title') }}</h1>
        <a href="{{ route('tickets.index') }}" class="text-sm font-medium text-accent hover:text-accent-hover">
            {{ __('workspace.nav.list') }}
        </a>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
        @foreach ($statuses as $status)
            @php($tickets = $columns->get($status->value, collect()))
            <div
                class="flex flex-col rounded-xl border border-line bg-raised p-3"
                @can('change_status_or_assign')
                    @dragover.prevent
                    @drop="$wire.moveTicket(dragging, '{{ $status->value }}'); dragging = null"
                @endcan
            >
                <div class="mb-3 flex items-center justify-between px-1">
                    <span class="text-sm font-semibold">{{ __('workspace.status.'.$status->value) }}</span>
                    <span class="rounded-full bg-track px-2 text-xs text-ink-soft">
                        {{ $tickets->count() }}
                    </span>
                </div>

                <div class="space-y-2">
                    @forelse ($tickets as $ticket)
                        <div
                            wire:key="ticket-{{ $ticket->id }}"
                            @can('change_status_or_assign')
                                draggable="true"
                                @dragstart="dragging = '{{ $ticket->id }}'"
                            @endcan
                            class="cursor-grab rounded-lg border border-line bg-card p-3 shadow-sm active:cursor-grabbing border-control"
                        >
                            <p class="truncate text-sm font-medium">{{ $ticket->subject }}</p>
                            <p class="mt-1 truncate text-xs text-ink-soft">{{ $ticket->requester_name }}</p>
                            <div class="mt-2 flex flex-wrap items-center gap-1">
                                @if ($ticket->priority)
                                    <span class="inline-block rounded bg-raised px-1.5 py-0.5 text-xs font-medium text-ink-soft">
                                        {{ __('workspace.priority.'.$ticket->priority->value) }}
                                    </span>
                                @endif
                                {{-- SLA countdown (FR-3.3), S2 --}}
                                <x-sla-badge :ticket="$ticket" />
                            </div>
                        </div>
                    @empty
                        <p class="px-1 py-6 text-center text-xs text-ink-soft">{{ __('workspace.board.empty') }}</p>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>
</div>
