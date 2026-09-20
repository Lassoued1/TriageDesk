<x-layouts.guest :title="__('demo.title')">
    <div class="w-full max-w-2xl">
        <div class="text-center">
            <h1 class="text-3xl font-semibold tracking-tight">{{ __('demo.heading') }}</h1>
            <p class="mt-3 text-base text-ink-soft">{{ __('demo.subheading') }}</p>
        </div>

        <div class="mt-8 flex flex-col items-center gap-3">
            <form method="POST" action="{{ route('demo.login') }}">
                @csrf
                <button
                    type="submit"
                    class="rounded-md bg-accent px-6 py-3 font-medium text-accent-on hover:bg-accent-hover focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2 focus:ring-offset-page"
                >
                    {{ __('demo.explore') }}
                </button>
            </form>
            {{-- Said plainly next to the button, not in a footnote: a reviewer
                 who clicks something labelled "explore" should already know it
                 will not let them change anything (§6.7). --}}
            <p class="text-xs text-ink-soft">{{ __('demo.read_only') }}</p>
        </div>

        <dl class="mt-10 grid gap-4 sm:grid-cols-3">
            @foreach (['triage', 'drafts', 'measures'] as $point)
                <div class="rounded-xl border border-line bg-card p-4">
                    <dt class="text-sm font-medium">{{ __('demo.points.'.$point.'.title') }}</dt>
                    <dd class="mt-1 text-sm text-ink-soft">{{ __('demo.points.'.$point.'.body') }}</dd>
                </div>
            @endforeach
        </dl>

        <p class="mt-8 text-center text-sm text-ink-soft">
            {{ __('demo.reset_notice') }}
        </p>

        <div class="mt-6 flex justify-center gap-4 text-sm">
            <a href="{{ route('contact') }}" class="font-medium text-accent hover:text-accent-hover">
                {{ __('demo.open_ticket') }}
            </a>
            <a href="{{ route('login') }}" class="font-medium text-ink-soft hover:text-ink">
                {{ __('demo.sign_in') }}
            </a>
            <a href="{{ route('privacy') }}" class="font-medium text-ink-soft hover:text-ink">
                {{ __('privacy.title') }}
            </a>
        </div>
    </div>
</x-layouts.guest>
