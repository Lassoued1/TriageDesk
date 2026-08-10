<div class="w-full max-w-lg">
    <div class="mb-8 text-center">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('contact.heading') }}</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('contact.subheading') }}</p>
    </div>

    @if ($submitted)
        <div class="rounded-xl border border-green-200 bg-green-50 p-6 text-center dark:border-green-900 dark:bg-green-950">
            <h2 class="text-lg font-semibold text-green-800 dark:text-green-300">{{ __('contact.success.heading') }}</h2>
            <p class="mt-1 text-sm text-green-700 dark:text-green-400">{{ __('contact.success.body') }}</p>
        </div>
    @else
        <form wire:submit="submit" class="space-y-5 rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <div>
                <label for="name" class="block text-sm font-medium">{{ __('contact.name') }}</label>
                <input
                    wire:model="name"
                    id="name"
                    type="text"
                    autocomplete="name"
                    required
                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-950"
                >
                @error('name')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="email" class="block text-sm font-medium">{{ __('contact.email') }}</label>
                <input
                    wire:model="email"
                    id="email"
                    type="email"
                    autocomplete="email"
                    required
                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-950"
                >
                @error('email')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="subject" class="block text-sm font-medium">{{ __('contact.subject') }}</label>
                <input
                    wire:model="subject"
                    id="subject"
                    type="text"
                    required
                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-950"
                >
                @error('subject')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="message" class="block text-sm font-medium">{{ __('contact.message') }}</label>
                <textarea
                    wire:model="message"
                    id="message"
                    rows="5"
                    required
                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-950"
                ></textarea>
                @error('message')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            {{-- Honeypot: hidden from people, irresistible to bots (FR-1.7).
                 The one string in the app left untranslated on purpose — no
                 human ever reads it, and a bot looking for "website" should
                 keep finding it whatever the visitor's language is. --}}
            <div class="hidden" aria-hidden="true">
                <label for="website">Website</label>
                <input wire:model="website" id="website" type="text" tabindex="-1" autocomplete="off">
            </div>

            <button
                type="submit"
                class="w-full rounded-md bg-indigo-600 px-4 py-2 font-medium text-white hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900"
            >
                <span wire:loading.remove wire:target="submit">{{ __('contact.submit') }}</span>
                <span wire:loading wire:target="submit">…</span>
            </button>

            {{-- On the form itself, not somewhere to be hunted for afterwards:
                 this is the moment the person decides to hand data over. --}}
            <p class="text-center text-xs text-gray-500 dark:text-gray-400">
                <a href="{{ route('privacy') }}" class="underline hover:text-gray-800 dark:hover:text-gray-200">
                    {{ __('contact.privacy') }}
                </a>
            </p>
        </form>
    @endif
</div>
