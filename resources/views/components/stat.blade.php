@props(['label', 'value' => null, 'unit' => '', 'precision' => 1])

{{-- A single headline figure. `null` means "not enough data yet", which is a
     different statement from zero and is shown as such. --}}
<div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
    <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $label }}</p>
    <p class="mt-1 text-2xl font-semibold tabular-nums">
        @if ($value === null)
            <span class="text-gray-300 dark:text-gray-700">—</span>
        @else
            {{ number_format((float) $value, $precision) }}<span class="ml-1 text-sm font-normal text-gray-500 dark:text-gray-400">{{ $unit }}</span>
        @endif
    </p>
</div>
