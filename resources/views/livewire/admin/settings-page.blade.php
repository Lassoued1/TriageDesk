<div>
    <div class="mb-6">
        <h1 class="text-xl font-semibold tracking-tight">{{ __('settings.title') }}</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('settings.subtitle') }}</p>
    </div>

    @if (session('settings-saved'))
        <div class="mb-4 rounded-md border border-green-300 bg-green-50 px-3 py-2 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-200">
            {{ session('settings-saved') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- AI knobs: threshold, model routing, cost alarm --}}
        <form wire:submit="saveAi" class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('settings.ai.title') }}</h2>

            <label class="block">
                <span class="mb-1 block text-sm font-medium">{{ __('settings.ai.threshold') }}</span>
                <input
                    wire:model="confidenceThreshold"
                    type="number" step="0.01" min="0" max="1"
                    class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950"
                />
                <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('settings.ai.threshold_help') }}</span>
                @error('confidenceThreshold')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </label>

            <label class="mt-4 block">
                <span class="mb-1 block text-sm font-medium">{{ __('settings.ai.model') }}</span>
                <select wire:model="triageModel" class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950">
                    @foreach ($models as $model)
                        <option value="{{ $model }}">{{ $model }}</option>
                    @endforeach
                </select>
                <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('settings.ai.model_help') }}</span>
                @error('triageModel')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </label>

            <label class="mt-4 block">
                <span class="mb-1 block text-sm font-medium">{{ __('settings.ai.cost_alarm') }}</span>
                <input
                    wire:model="dailyCostAlarmEur"
                    type="number" step="0.01" min="0"
                    class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950"
                />
                <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('settings.ai.cost_alarm_help') }}</span>
                @error('dailyCostAlarmEur')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </label>

            <button type="submit" class="mt-4 rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500">
                {{ __('settings.save') }}
            </button>
        </form>

        {{-- SLA: per-priority first-response targets (FR-3.3) --}}
        <form wire:submit="saveSla" class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('settings.sla.title') }}</h2>

            <div class="space-y-3">
                @foreach ($priorities as $priority)
                    <label class="flex items-center justify-between gap-3">
                        <span class="text-sm font-medium">{{ __('workspace.priority.'.$priority->value) }}</span>
                        <span class="flex items-center gap-2">
                            <input
                                wire:model="slaMinutes.{{ $priority->value }}"
                                type="number" min="1" step="1"
                                class="w-28 rounded-md border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950"
                            />
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('settings.sla.minutes') }}</span>
                        </span>
                    </label>
                    @error('slaMinutes.'.$priority->value)
                        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                @endforeach
            </div>

            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">{{ __('settings.sla.help') }}</p>

            <button type="submit" class="mt-4 rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500">
                {{ __('settings.save') }}
            </button>
        </form>

        {{-- Categories: the classification set triage picks from (§4.3) --}}
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('settings.categories.title') }}</h2>

            <form wire:submit="addCategory" class="mb-4 flex items-end gap-2">
                <label class="flex-1">
                    <span class="mb-1 block text-sm font-medium">{{ __('settings.categories.add') }}</span>
                    <input
                        wire:model="newCategory"
                        type="text"
                        placeholder="{{ __('settings.categories.placeholder') }}"
                        class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950"
                    />
                </label>
                <button type="submit" class="rounded-md bg-gray-800 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 dark:bg-gray-700 dark:hover:bg-gray-600">
                    {{ __('settings.categories.add_button') }}
                </button>
            </form>
            @error('newCategory')
                <p class="-mt-2 mb-3 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror

            <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-800">
                @forelse ($categories as $category)
                    <li wire:key="cat-{{ $category->id }}" class="flex items-center justify-between py-2">
                        <span class="{{ $category->active ? '' : 'text-gray-400 line-through dark:text-gray-600' }}">
                            {{ $category->name }}
                            <span class="ml-1 text-xs text-gray-400">{{ $category->slug }}</span>
                        </span>
                        <button
                            wire:click="toggleCategory('{{ $category->id }}')"
                            type="button"
                            class="text-xs font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                        >
                            {{ $category->active ? __('settings.categories.retire') : __('settings.categories.restore') }}
                        </button>
                    </li>
                @empty
                    <li class="py-6 text-center text-gray-400 dark:text-gray-600">{{ __('settings.categories.empty') }}</li>
                @endforelse
            </ul>

            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">{{ __('settings.categories.help') }}</p>
        </div>
    </div>
</div>
