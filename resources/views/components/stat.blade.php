@props(['label', 'value' => null, 'unit' => '', 'precision' => 1])

{{-- A single headline figure. `null` means "not enough data yet", which is a
     different statement from zero and is shown as such. --}}
<div class="rounded-xl border border-line bg-card p-4">
    <p class="text-xs font-medium uppercase tracking-wide text-ink-soft">{{ $label }}</p>
    <p class="mt-1 text-2xl font-semibold tabular-nums">
        @if ($value === null)
            <span class="text-ink-soft">—</span>
        @else
            {{ number_format((float) $value, $precision) }}<span class="ml-1 text-sm font-normal text-ink-soft">{{ $unit }}</span>
        @endif
    </p>
</div>
