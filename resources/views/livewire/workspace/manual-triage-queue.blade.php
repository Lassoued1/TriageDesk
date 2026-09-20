<div>
    <div class="mb-6 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">{{ __('workspace.triage_queue.title') }}</h1>
            <p class="mt-1 text-sm text-ink-soft">{{ __('workspace.triage_queue.subtitle') }}</p>
        </div>
        <a href="{{ route('tickets.index') }}" class="text-sm font-medium text-accent hover:text-accent-hover">
            {{ __('workspace.nav.list') }}
        </a>
    </div>

    <div class="space-y-4">
        @forelse ($tickets as $ticket)
            @php($triage = $ticket->latestTriageResult)
            <div wire:key="queue-{{ $ticket->id }}" class="rounded-xl border border-line bg-card p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <a href="{{ route('tickets.show', $ticket) }}" class="font-medium text-accent hover:text-accent-hover">
                            {{ $ticket->subject }}
                        </a>
                        <p class="mt-0.5 text-xs text-ink-soft">
                            {{ $ticket->requester_name }} &lt;{{ $ticket->requester_email }}&gt;
                        </p>
                    </div>

                    {{-- Why this ticket is in the queue (triage_results.outcome). --}}
                    <span @class([
                        'shrink-0 rounded px-2 py-0.5 text-xs font-semibold uppercase',
                        'bg-warn-bg text-warn' => $triage?->outcome === \App\Enums\TriageOutcome::LowConfidence,
                        'bg-danger-bg text-danger' => $triage?->outcome !== \App\Enums\TriageOutcome::LowConfidence,
                    ])>
                        {{ __('workspace.triage_queue.outcome.'.($triage?->outcome->value ?? 'failed')) }}
                    </span>
                </div>

                {{-- The model's suggestion, with any field below the threshold highlighted. --}}
                @if ($triage?->min_confidence !== null)
                    <dl class="mt-3 grid grid-cols-2 gap-2 text-xs sm:grid-cols-4">
                        @foreach ([
                            'category' => [$triage->category_value, $triage->category_confidence],
                            'priority' => [$triage->priority_value, $triage->priority_confidence],
                            'sentiment' => [$triage->sentiment_value, $triage->sentiment_confidence],
                            'language' => [$triage->language_value, $triage->language_confidence],
                        ] as $field => [$value, $confidence])
                            @php($weak = $confidence !== null && (float) $confidence < $threshold)
                            <div @class([
                                'rounded-md border px-2 py-1',
                                'border-warn-line bg-warn-bg' => $weak,
                                'border-line' => ! $weak,
                            ])>
                                <dt class="text-ink-soft">{{ __('workspace.columns.'.$field) }}</dt>
                                <dd class="font-medium">
                                    {{ $value ?? '—' }}
                                    @if ($confidence !== null)
                                        <span @class([
                                            'ml-1 font-normal',
                                            'text-warn' => $weak,
                                            'text-ink-soft' => ! $weak,
                                        ])>{{ number_format((float) $confidence, 2) }}</span>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>

                    @if ($triage->summary)
                        <p class="mt-2 text-sm text-ink-soft">{{ $triage->summary }}</p>
                    @endif
                @else
                    <p class="mt-3 text-sm text-ink-soft">{{ __('workspace.triage_queue.no_suggestion') }}</p>
                @endif

                {{-- Manual labelling — the action that clears the queue entry. --}}
                @can('change_status_or_assign')
                    <div class="mt-4 flex flex-wrap items-end gap-3 border-t border-line pt-3">
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-ink-soft">{{ __('workspace.filters.category') }}</span>
                            <select wire:model="labels.{{ $ticket->id }}.category" class="block rounded-md border border-control px-2 py-1.5 text-sm bg-field">
                                <option value="">{{ __('workspace.triage_queue.choose') }}</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-ink-soft">{{ __('workspace.filters.priority') }}</span>
                            <select wire:model="labels.{{ $ticket->id }}.priority" class="block rounded-md border border-control px-2 py-1.5 text-sm bg-field">
                                <option value="">{{ __('workspace.triage_queue.choose') }}</option>
                                @foreach ($priorities as $priorityCase)
                                    <option value="{{ $priorityCase->value }}">{{ __('workspace.priority.'.$priorityCase->value) }}</option>
                                @endforeach
                            </select>
                        </label>

                        <button
                            wire:click="applyLabels('{{ $ticket->id }}')"
                            type="button"
                            class="rounded-md bg-accent px-4 py-2 text-sm font-medium text-accent-on hover:bg-accent-hover"
                        >
                            {{ __('workspace.triage_queue.apply') }}
                        </button>

                        @error('labels.'.$ticket->id)
                            <p class="w-full text-sm text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                @endcan
            </div>
        @empty
            <p class="rounded-xl border border-dashed border-control px-3 py-10 text-center text-sm text-ink-soft">
                {{ __('workspace.triage_queue.empty') }}
            </p>
        @endforelse
    </div>
</div>
