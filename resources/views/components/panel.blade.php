@props(['title'])

<div class="rounded-xl border border-line bg-card p-4">
    <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-ink-soft">{{ $title }}</h2>
    {{ $slot }}
</div>
