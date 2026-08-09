{{-- A horizontal bar chart in plain CSS (FR-5.1–5.3).

     No chart library: the three dashboards need bars and nothing else, and a
     runtime dependency for that would cost more than it carries. --}}
@props(['rows', 'labelKey' => 'label', 'valueKey' => 'count', 'format' => null])

@php
    $max = collect($rows)->max($valueKey) ?: 1;
@endphp

<ul class="space-y-1">
    @forelse ($rows as $row)
        <li class="flex items-center gap-2 text-xs">
            <span class="w-24 shrink-0 truncate text-gray-500 dark:text-gray-400">{{ $row[$labelKey] }}</span>
            <span class="h-3 flex-1 overflow-hidden rounded bg-gray-100 dark:bg-gray-800">
                <span
                    class="block h-full rounded bg-indigo-500"
                    style="width: {{ $row[$valueKey] > 0 ? max(2, round($row[$valueKey] / $max * 100)) : 0 }}%"
                ></span>
            </span>
            <span class="w-16 shrink-0 text-right font-medium tabular-nums">
                {{ $format ? $format($row[$valueKey]) : $row[$valueKey] }}
            </span>
        </li>
    @empty
        <li class="py-4 text-center text-xs text-gray-400 dark:text-gray-600">{{ __('dashboard.no_data') }}</li>
    @endforelse
</ul>
