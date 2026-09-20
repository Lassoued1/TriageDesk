<div class="w-full max-w-sm">
    <div class="mb-8 text-center">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.login.heading') }}</h1>
        <p class="mt-1 text-sm text-ink-soft">{{ __('auth.login.subheading') }}</p>
    </div>

    <form wire:submit="authenticate" class="space-y-5 rounded-xl border border-line bg-card p-6 shadow-sm">
        <div>
            <label for="email" class="block text-sm font-medium">{{ __('auth.login.email') }}</label>
            <input
                wire:model="email"
                id="email"
                type="email"
                autocomplete="email"
                required
                autofocus
                class="mt-1 block w-full rounded-md border border-control px-3 py-2 shadow-sm focus:border-accent focus:ring-accent bg-field"
            >
            @error('email')
                <p class="mt-1 text-sm text-danger">{{ $message }}</p>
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
                class="mt-1 block w-full rounded-md border border-control px-3 py-2 shadow-sm focus:border-accent focus:ring-accent bg-field"
            >
            @error('password')
                <p class="mt-1 text-sm text-danger">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input wire:model="remember" type="checkbox" class="rounded border-control text-accent focus:ring-accent">
            {{ __('auth.login.remember') }}
        </label>

        <button
            type="submit"
            class="w-full rounded-md bg-accent px-4 py-2 font-medium text-accent-on hover:bg-accent-hover focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2 focus:ring-offset-page"
        >
            <span wire:loading.remove wire:target="authenticate">{{ __('auth.login.submit') }}</span>
            <span wire:loading wire:target="authenticate">…</span>
        </button>
    </form>
</div>
