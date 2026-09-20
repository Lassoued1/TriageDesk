<div>
    <div class="mb-6">
        <a href="{{ route('tickets.index') }}" class="text-sm font-medium text-accent hover:text-accent-hover">
            &larr; {{ __('workspace.nav.list') }}
        </a>
        <h1 class="mt-2 text-xl font-semibold tracking-tight">{{ $ticket->subject }}</h1>
        <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-ink-soft">
            <span>{{ $ticket->requester_name }} &lt;{{ $ticket->requester_email }}&gt;</span>
            {{-- SLA countdown (FR-3.3), S4 --}}
            <x-sla-badge :ticket="$ticket" />
        </p>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Conversation thread + internal notes --}}
        <div class="lg:col-span-2">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-ink-soft">{{ __('workspace.detail.thread') }}</h2>

            <div class="space-y-3">
                @forelse ($messages as $message)
                    @php($isNote = $message->kind === \App\Enums\MessageKind::InternalNote)
                    <div class="rounded-xl border p-4 {{ $isNote
                        ? 'border-warn-line bg-warn-bg'
                        : 'border-line bg-card' }}">
                        <div class="mb-1 flex items-center justify-between text-xs text-ink-soft">
                            <span class="font-medium">
                                @if ($isNote)
                                    {{ $message->author?->name ?? '—' }}
                                    <span class="ml-2 rounded bg-warn-bg px-1.5 py-0.5 font-semibold uppercase text-warn">
                                        {{ __('workspace.detail.internal_badge') }}
                                    </span>
                                @elseif ($message->kind === \App\Enums\MessageKind::AgentReply)
                                    {{ $message->author?->name ?? __('workspace.detail.agent') }}
                                @else
                                    {{ $ticket->requester_name }}
                                @endif
                            </span>
                            <time>{{ $message->created_at?->diffForHumans() }}</time>
                        </div>
                        <p class="whitespace-pre-wrap text-sm text-ink">{{ $message->body_text }}</p>

                        @if ($message->attachments->isNotEmpty())
                            <ul class="mt-3 space-y-1 border-t border-line pt-2 text-xs">
                                @foreach ($message->attachments as $attachment)
                                    <li>
                                        <a href="{{ route('attachments.download', $attachment) }}" class="text-accent hover:text-accent-hover">
                                            📎 {{ $attachment->filename }}
                                        </a>
                                        <span class="text-ink-soft">({{ number_format($attachment->size_bytes / 1024, 1) }} KB)</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-ink-soft">{{ __('workspace.detail.no_messages') }}</p>
                @endforelse
            </div>

            {{-- S4 draft editor (FR-4.3): streamed reply + citations panel. --}}
            @can('generate_draft')
                <div class="mt-6">
                    @include('livewire.workspace.partials.draft-editor')
                </div>
            @endcan

            @can('change_status_or_assign')
                <form wire:submit="addNote" class="mt-5">
                    <label for="note" class="mb-1 block text-sm font-medium">{{ __('workspace.detail.add_note') }}</label>
                    <textarea
                        wire:model="note"
                        id="note"
                        rows="3"
                        placeholder="{{ __('workspace.detail.note_placeholder') }}"
                        class="block w-full rounded-md border border-control px-3 py-2 text-sm shadow-sm focus:border-accent focus:ring-accent bg-field"
                    ></textarea>
                    @error('note')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                    <button type="submit" class="mt-2 rounded-md bg-warn px-4 py-2 text-sm font-medium text-accent-on hover:bg-warn">
                        {{ __('workspace.detail.note_submit') }}
                    </button>
                </form>
            @endcan
        </div>

        {{-- Sidebar: triage panel, status/assignment, activity log --}}
        <div class="space-y-6">
            {{-- Status + assignment --}}
            <div class="rounded-xl border border-line bg-card p-4">
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-ink-soft">{{ __('workspace.detail.manage') }}</h2>

                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-ink-soft">{{ __('workspace.detail.status') }}</span>
                    @can('change_status_or_assign')
                        <select wire:model.live="statusValue" class="block w-full rounded-md border border-control px-2 py-1.5 text-sm bg-field">
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}">{{ __('workspace.status.'.$status->value) }}</option>
                            @endforeach
                        </select>
                    @else
                        <span class="text-sm">{{ __('workspace.status.'.$ticket->status->value) }}</span>
                    @endcan
                </label>

                <label class="mt-3 block">
                    <span class="mb-1 block text-xs font-medium text-ink-soft">{{ __('workspace.detail.assignee') }}</span>
                    @can('change_status_or_assign')
                        <select wire:model.live="assigneeId" class="block w-full rounded-md border border-control px-2 py-1.5 text-sm bg-field">
                            <option value="">{{ __('workspace.filters.unassigned') }}</option>
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->id }}">{{ $agent->name }}</option>
                            @endforeach
                        </select>
                        <button wire:click="assignToMe" type="button" class="mt-2 text-xs font-medium text-accent hover:text-accent-hover">
                            {{ __('workspace.detail.assign_to_me') }}
                        </button>
                    @else
                        <span class="text-sm">{{ $ticket->assignee?->name ?? __('workspace.filters.unassigned') }}</span>
                    @endcan
                </label>
            </div>

            {{-- Triage panel (labels; confidences arrive with the triage pipeline, Sprint 2) --}}
            <div class="rounded-xl border border-line bg-card p-4">
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-ink-soft">{{ __('workspace.detail.triage') }}</h2>
                @if ($ticket->priority || $ticket->category_id || $ticket->language || $ticket->sentiment)
                    <dl class="space-y-1 text-sm">
                        <div class="flex justify-between"><dt class="text-ink-soft">{{ __('workspace.columns.priority') }}</dt><dd>{{ $ticket->priority ? __('workspace.priority.'.$ticket->priority->value) : '—' }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-soft">{{ __('workspace.columns.category') }}</dt><dd>{{ $ticket->category?->name ?? '—' }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-soft">{{ __('workspace.columns.language') }}</dt><dd class="uppercase">{{ $ticket->language ?? '—' }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-soft">{{ __('workspace.detail.sentiment') }}</dt><dd>{{ $ticket->sentiment?->value ?? '—' }}</dd></div>
                    </dl>
                    @if ($ticket->summary)
                        <p class="mt-3 text-sm text-ink-soft">{{ $ticket->summary }}</p>
                    @endif
                @else
                    <p class="text-sm text-ink-soft">{{ __('workspace.detail.not_triaged') }}</p>
                @endif

                @if (session('triage-rerun'))
                    <p class="mt-3 rounded-md border border-ok-line bg-ok-bg px-2 py-1 text-xs text-ok">
                        {{ session('triage-rerun') }}
                    </p>
                @endif

                {{-- Re-run after new details arrive (FR-2.5) --}}
                @can('rerun_triage')
                    <button
                        wire:click="rerunTriage"
                        wire:loading.attr="disabled"
                        type="button"
                        class="mt-3 rounded-md border border-accent px-3 py-1.5 text-xs font-medium text-accent hover:bg-accent-soft disabled:opacity-50"
                    >
                        {{ __('workspace.detail.rerun_triage') }}
                    </button>
                @endcan
            </div>

            {{-- Activity log --}}
            <div class="rounded-xl border border-line bg-card p-4">
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-ink-soft">{{ __('workspace.detail.activity') }}</h2>
                <ul class="space-y-2 text-xs text-ink-soft">
                    @forelse ($activities as $activity)
                        <li class="flex items-start justify-between gap-2">
                            <span>
                                <span class="font-medium text-ink">{{ $activity->user?->name ?? '—' }}</span>
                                @if ($activity->event === 'status_changed')
                                    {{ __('workspace.activity.status_changed', [
                                        'from' => __('workspace.status.'.($activity->payload['from'] ?? '')),
                                        'to' => __('workspace.status.'.($activity->payload['to'] ?? '')),
                                    ]) }}
                                @elseif ($activity->event === 'assigned')
                                    {{ __('workspace.activity.assigned') }}
                                @elseif ($activity->event === 'unassigned')
                                    {{ __('workspace.activity.unassigned') }}
                                @elseif ($activity->event === 'manually_triaged')
                                    {{ __('workspace.activity.manually_triaged') }}
                                @elseif ($activity->event === 'triage_rerun')
                                    {{ __('workspace.activity.triage_rerun') }}
                                @else
                                    {{ $activity->event }}
                                @endif
                            </span>
                            <time class="shrink-0">{{ $activity->created_at?->diffForHumans() }}</time>
                        </li>
                    @empty
                        <li class="text-ink-soft">{{ __('workspace.detail.no_activity') }}</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
