@props(['ticket'])

@php
    $state = app(\App\Support\SlaClock::class)->stateOf($ticket);
@endphp

@if ($state !== \App\Enums\SlaState::Untracked)
    @if ($state->isLive())
        {{-- Live countdown (FR-3.3): the deadline is rendered as a timestamp and
             the label is recomputed in the browser, so a board left open does
             not quietly show a stale "due in 5 min". --}}
        <span
            x-data="slaBadge({
                dueAt: @js($ticket->sla_due_at?->toIso8601String()),
                units: @js([
                    'day' => __('workspace.sla.unit_day'),
                    'hour' => __('workspace.sla.unit_hour'),
                    'minute' => __('workspace.sla.unit_minute'),
                ]),
                overdue: @js(__('workspace.sla.overdue')),
                due: @js(__('workspace.sla.due_in')),
            })"
            x-bind:class="overdue
                ? 'bg-red-100 text-red-800 dark:bg-red-950/60 dark:text-red-200'
                : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300'"
            {{ $attributes->merge(['class' => 'inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium']) }}
            x-text="label"
            title="{{ $ticket->sla_due_at?->toDayDateTimeString() }}"
        >{{ $state === \App\Enums\SlaState::Overdue
            ? __('workspace.sla.overdue')
            : __('workspace.sla.due_in') }}</span>
    @else
        {{-- Settled: an answered ticket keeps a quiet record of whether the
             target was honoured, and stops counting. --}}
        <span
            {{ $attributes->merge(['class' => 'inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium '.
                ($state->isBreach()
                    ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200'
                    : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200')]) }}
            title="{{ $ticket->first_response_at?->toDayDateTimeString() }}"
        >
            {{ $state->isBreach() ? __('workspace.sla.answered_late') : __('workspace.sla.answered_in_time') }}
        </span>
    @endif
@endif
