<div class="w-full max-w-lg">
    <div class="mb-8 text-center">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('contact.heading') }}</h1>
        <p class="mt-1 text-sm text-ink-soft">{{ __('contact.subheading') }}</p>
    </div>

    @if ($submitted)
        <div class="rounded-xl border border-ok-line bg-ok-bg p-6 text-center">
            <h2 class="text-lg font-semibold text-ok">{{ __('contact.success.heading') }}</h2>
            <p class="mt-1 text-sm text-ok">{{ __('contact.success.body') }}</p>
        </div>
    @else
        <form wire:submit="submit" class="space-y-5 rounded-xl border border-line bg-card p-6 shadow-sm">
            <div>
                <label for="name" class="block text-sm font-medium">{{ __('contact.name') }}</label>
                <input
                    wire:model="name"
                    id="name"
                    type="text"
                    autocomplete="name"
                    required
                    class="mt-1 block w-full rounded-md border border-control px-3 py-2 shadow-sm focus:border-accent focus:ring-accent bg-field"
                >
                @error('name')
                    <p class="mt-1 text-sm text-danger">{{ $message }}</p>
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
                    class="mt-1 block w-full rounded-md border border-control px-3 py-2 shadow-sm focus:border-accent focus:ring-accent bg-field"
                >
                @error('email')
                    <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="subject" class="block text-sm font-medium">{{ __('contact.subject') }}</label>
                <input
                    wire:model="subject"
                    id="subject"
                    type="text"
                    required
                    class="mt-1 block w-full rounded-md border border-control px-3 py-2 shadow-sm focus:border-accent focus:ring-accent bg-field"
                >
                @error('subject')
                    <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="message" class="block text-sm font-medium">{{ __('contact.message') }}</label>
                <textarea
                    wire:model="message"
                    id="message"
                    rows="5"
                    required
                    class="mt-1 block w-full rounded-md border border-control px-3 py-2 shadow-sm focus:border-accent focus:ring-accent bg-field"
                ></textarea>
                @error('message')
                    <p class="mt-1 text-sm text-danger">{{ $message }}</p>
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
                class="w-full rounded-md bg-accent px-4 py-2 font-medium text-accent-on hover:bg-accent-hover focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2 focus:ring-offset-page"
            >
                <span wire:loading.remove wire:target="submit">{{ __('contact.submit') }}</span>
                <span wire:loading wire:target="submit">…</span>
            </button>

            {{-- On the form itself, not somewhere to be hunted for afterwards:
                 this is the moment the person decides to hand data over. --}}
            <p class="text-center text-xs text-ink-soft">
                <a href="{{ route('privacy') }}" class="underline hover:text-ink">
                    {{ __('contact.privacy') }}
                </a>
            </p>
        </form>
    @endif
</div>
