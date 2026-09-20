<div>
    <div class="mb-6">
        <h1 class="text-xl font-semibold tracking-tight">{{ __('settings.title') }}</h1>
        <p class="mt-1 text-sm text-ink-soft">{{ __('settings.subtitle') }}</p>
    </div>

    @if (session('settings-saved'))
        <div class="mb-4 rounded-md border border-ok-line bg-ok-bg px-3 py-2 text-sm text-ok">
            {{ session('settings-saved') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- AI knobs: threshold, model routing, cost alarm --}}
        <form wire:submit="saveAi" class="rounded-xl border border-line bg-card p-4">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-ink-soft">{{ __('settings.ai.title') }}</h2>

            <label class="block">
                <span class="mb-1 block text-sm font-medium">{{ __('settings.ai.threshold') }}</span>
                <input
                    wire:model="confidenceThreshold"
                    type="number" step="0.01" min="0" max="1"
                    class="block w-full rounded-md border border-control px-3 py-2 text-sm bg-field"
                />
                <span class="mt-1 block text-xs text-ink-soft">{{ __('settings.ai.threshold_help') }}</span>
                @error('confidenceThreshold')
                    <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                @enderror
            </label>

            <label class="mt-4 block">
                <span class="mb-1 block text-sm font-medium">{{ __('settings.ai.model') }}</span>
                <select wire:model="triageModel" class="block w-full rounded-md border border-control px-3 py-2 text-sm bg-field">
                    @foreach ($models as $model)
                        <option value="{{ $model }}">{{ $model }}</option>
                    @endforeach
                </select>
                <span class="mt-1 block text-xs text-ink-soft">{{ __('settings.ai.model_help') }}</span>
                @error('triageModel')
                    <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                @enderror
            </label>

            <label class="mt-4 block">
                <span class="mb-1 block text-sm font-medium">{{ __('settings.ai.cost_alarm') }}</span>
                <input
                    wire:model="dailyCostAlarmEur"
                    type="number" step="0.01" min="0"
                    class="block w-full rounded-md border border-control px-3 py-2 text-sm bg-field"
                />
                <span class="mt-1 block text-xs text-ink-soft">{{ __('settings.ai.cost_alarm_help') }}</span>
                @error('dailyCostAlarmEur')
                    <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                @enderror
            </label>

            <button type="submit" class="mt-4 rounded-md bg-accent px-4 py-2 text-sm font-medium text-accent-on hover:bg-accent-hover">
                {{ __('settings.save') }}
            </button>
        </form>

        {{-- SLA: per-priority first-response targets (FR-3.3) --}}
        <form wire:submit="saveSla" class="rounded-xl border border-line bg-card p-4">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-ink-soft">{{ __('settings.sla.title') }}</h2>

            <div class="space-y-3">
                @foreach ($priorities as $priority)
                    <label class="flex items-center justify-between gap-3">
                        <span class="text-sm font-medium">{{ __('workspace.priority.'.$priority->value) }}</span>
                        <span class="flex items-center gap-2">
                            <input
                                wire:model="slaMinutes.{{ $priority->value }}"
                                type="number" min="1" step="1"
                                class="w-28 rounded-md border border-control px-3 py-1.5 text-sm bg-field"
                            />
                            <span class="text-xs text-ink-soft">{{ __('settings.sla.minutes') }}</span>
                        </span>
                    </label>
                    @error('slaMinutes.'.$priority->value)
                        <p class="text-sm text-danger">{{ $message }}</p>
                    @enderror
                @endforeach
            </div>

            <p class="mt-3 text-xs text-ink-soft">{{ __('settings.sla.help') }}</p>

            <button type="submit" class="mt-4 rounded-md bg-accent px-4 py-2 text-sm font-medium text-accent-on hover:bg-accent-hover">
                {{ __('settings.save') }}
            </button>
        </form>

        {{-- Categories: the classification set triage picks from (§4.3) --}}
        <div class="rounded-xl border border-line bg-card p-4">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-ink-soft">{{ __('settings.categories.title') }}</h2>

            <form wire:submit="addCategory" class="mb-4 flex items-end gap-2">
                <label class="flex-1">
                    <span class="mb-1 block text-sm font-medium">{{ __('settings.categories.add') }}</span>
                    <input
                        wire:model="newCategory"
                        type="text"
                        placeholder="{{ __('settings.categories.placeholder') }}"
                        class="block w-full rounded-md border border-control px-3 py-2 text-sm bg-field"
                    />
                </label>
                <button type="submit" class="rounded-md border border-control bg-card px-4 py-2 text-sm font-medium text-ink hover:bg-raised">
                    {{ __('settings.categories.add_button') }}
                </button>
            </form>
            @error('newCategory')
                <p class="-mt-2 mb-3 text-sm text-danger">{{ $message }}</p>
            @enderror

            <ul class="divide-y divide-line text-sm">
                @forelse ($categories as $category)
                    <li wire:key="cat-{{ $category->id }}" class="flex items-center justify-between py-2">
                        <span class="{{ $category->active ? '':'text-ink-soft line-through text-ink-soft' }}">
                            {{ $category->name }}
                            <span class="ml-1 text-xs text-ink-soft">{{ $category->slug }}</span>
                        </span>
                        <button
                            wire:click="toggleCategory('{{ $category->id }}')"
                            type="button"
                            class="text-xs font-medium text-accent hover:text-accent-hover"
                        >
                            {{ $category->active ? __('settings.categories.retire') : __('settings.categories.restore') }}
                        </button>
                    </li>
                @empty
                    <li class="py-6 text-center text-ink-soft">{{ __('settings.categories.empty') }}</li>
                @endforelse
            </ul>

            <p class="mt-3 text-xs text-ink-soft">{{ __('settings.categories.help') }}</p>
        </div>
    </div>
</div>
