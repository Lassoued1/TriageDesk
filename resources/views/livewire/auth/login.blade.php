<div class="w-full max-w-sm">
    <div class="mb-8 text-center">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.login.heading') }}</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('auth.login.subheading') }}</p>
    </div>

    <form wire:submit="authenticate" class="space-y-5 rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-800 dark:bg-gray-900">
        <div>
            <label for="email" class="block text-sm font-medium">{{ __('auth.login.email') }}</label>
            <input
                wire:model="email"
                id="email"
                type="email"
                autocomplete="email"
                required
                autofocus
                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-950"
            >
            @error('email')
                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="block text-sm font-medium">{{ __('auth.login.password') }}</label>
            <input
                wire:model="password"
                id="password"
                type="password"
                autocomplete="current-password"
                required
                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-950"
            >
            @error('password')
                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input wire:model="remember" type="checkbox" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
            {{ __('auth.login.remember') }}
        </label>

        <button
            type="submit"
            class="w-full rounded-md bg-indigo-600 px-4 py-2 font-medium text-white hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900"
        >
            <span wire:loading.remove wire:target="authenticate">{{ __('auth.login.submit') }}</span>
            <span wire:loading wire:target="authenticate">…</span>
        </button>
    </form>
</div>
