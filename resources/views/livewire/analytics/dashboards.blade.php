<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">{{ __('dashboard.title') }}</h1>
            <p class="mt-1 text-sm text-ink-soft">{{ __('dashboard.subtitle') }}</p>
        </div>

        <div class="flex items-center gap-4">
            {{-- Every figure on every tab, for the window on screen (FR-5.4). --}}
            <a href="{{ route('exports.metrics', ['days' => $activeDays]) }}" class="text-xs font-medium text-ink-soft hover:text-ink">
                {{ __('dashboard.export') }}
            </a>

            <div class="flex gap-1 rounded-md border border-line p-0.5">
                @foreach ($this->windows() as $window)
                    <button
                        wire:click="$set('days', {{ $window }})"
                        type="button"
                        @class([
                            'rounded px-2.5 py-1 text-xs font-medium',
                            'bg-accent text-accent-on' => $activeDays === $window,
                            'text-ink-soft hover:bg-raised' => $activeDays !== $window,
                        ])
                    >
                        {{ __('dashboard.days', ['count' => $window]) }}
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    <nav class="mb-5 flex gap-1 border-b border-line">
        @foreach (['ops', 'ai', 'cost'] as $name)
            <button
                wire:click="$set('tab', '{{ $name }}')"
                type="button"
                @class([
                    '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                    'border-accent text-accent' => $activeTab === $name,
                    'border-transparent text-ink-soft hover:text-ink' => $activeTab !== $name,
                ])
            >
                {{ __('dashboard.tab.'.$name) }}
            </button>
        @endforeach
    </nav>

    @if ($activeTab === 'ops')
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <x-stat :label="__('dashboard.ops.median_frt')" :value="$medianFrt" unit="min" />
            <x-stat :label="__('dashboard.ops.median_resolution')" :value="$medianResolution" unit="min" />
            <x-stat :label="__('dashboard.ops.sla_compliance')" :value="$slaCompliance" unit="%" />
        </div>

        <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-panel :title="__('dashboard.ops.volume_by_day')">
                @include('livewire.analytics.partials.bars', ['rows' => $volumeByDay, 'labelKey' => 'date'])
            </x-panel>
            <div class="space-y-4">
                <x-panel :title="__('dashboard.ops.by_category')">
                    @include('livewire.analytics.partials.bars', ['rows' => $volumeByCategory])
                </x-panel>
                <x-panel :title="__('dashboard.ops.by_priority')">
                    @include('livewire.analytics.partials.bars', ['rows' => $volumeByPriority])
                </x-panel>
            </div>
        </div>
    @elseif ($activeTab === 'ai')
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-stat :label="__('dashboard.ai.acceptance_rate')" :value="$acceptanceRate" unit="%" />
            <x-stat :label="__('dashboard.ai.manual_triage_rate')" :value="$manualTriageRate" unit="%" />
        </div>

        <div class="mt-4">
            <x-panel :title="__('dashboard.ai.confidence')">
                @include('livewire.analytics.partials.bars', ['rows' => $confidence])
                <p class="mt-3 text-xs text-ink-soft">{{ __('dashboard.ai.confidence_help') }}</p>
            </x-panel>
        </div>

        <p class="mt-4 text-xs text-ink-soft">{{ __('dashboard.ai.acceptance_help') }}</p>
    @else
        {{-- The alarm surfaces where the money is being read about, not only in
             a log nobody opens on a good day (FR-6.2, DEPLOYMENT §7). --}}
        @if ($costAlarm !== null)
            <div class="mb-4 rounded-lg border border-warn-line bg-warn-bg px-4 py-3 text-sm text-warn">
                {{ __('dashboard.cost.alarm', ['spend' => number_format($costAlarm['spend'], 4), 'threshold' => number_format($costAlarm['threshold'], 2)]) }}
            </div>
        @endif

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <x-stat :label="__('dashboard.cost.total')" :value="$totalCost" unit="€" :precision="4" />
            <x-stat :label="__('dashboard.cost.per_ticket')" :value="$averageCostPerTicket" unit="€" :precision="4" />
            <x-stat :label="__('dashboard.cost.cache_hit')" :value="$cacheHitRate" unit="%" />
        </div>

        <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-panel :title="__('dashboard.cost.per_day')">
                @include('livewire.analytics.partials.bars', [
                    'rows' => $perDay,
                    'labelKey' => 'date',
                    'valueKey' => 'cost',
                    'format' => fn ($v) => number_format((float) $v, 4),
                ])
            </x-panel>
            <x-panel :title="__('dashboard.cost.tokens_per_day')">
                @include('livewire.analytics.partials.bars', [
                    'rows' => $perDay,
                    'labelKey' => 'date',
                    'valueKey' => 'tokens',
                ])
            </x-panel>
        </div>

        {{-- Honest rather than reassuring: 0 % here is a real reading, not a bug. --}}
        <p class="mt-4 text-xs text-ink-soft">{{ __('dashboard.cost.cache_help') }}</p>
    @endif
</div>
