<x-layouts.guest :title="__('demo.title')">
    <div class="w-full max-w-2xl">
        <div class="text-center">
            <h1 class="text-3xl font-semibold tracking-tight">{{ __('demo.heading') }}</h1>
            <p class="mt-3 text-base text-gray-600 dark:text-gray-400">{{ __('demo.subheading') }}</p>
        </div>

        <div class="mt-8 flex flex-col items-center gap-3">
            <form method="POST" action="{{ route('demo.login') }}">
                @csrf
                <button
                    type="submit"
                    class="rounded-md bg-indigo-600 px-6 py-3 font-medium text-white hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-950"
                >
                    {{ __('demo.explore') }}
                </button>
            </form>
            {{-- Said plainly next to the button, not in a footnote: a reviewer
                 who clicks something labelled "explore" should already know it
                 will not let them change anything (§6.7). --}}
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('demo.read_only') }}</p>
        </div>

        <dl class="mt-10 grid gap-4 sm:grid-cols-3">
            @foreach (['triage', 'drafts', 'measures'] as $point)
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                    <dt class="text-sm font-medium">{{ __('demo.points.'.$point.'.title') }}</dt>
                    <dd class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ __('demo.points.'.$point.'.body') }}</dd>
                </div>
            @endforeach
        </dl>

        <p class="mt-8 text-center text-sm text-gray-500 dark:text-gray-400">
            {{ __('demo.reset_notice') }}
        </p>

        <div class="mt-6 flex justify-center gap-4 text-sm">
            <a href="{{ route('contact') }}" class="font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">
                {{ __('demo.open_ticket') }}
            </a>
            <a href="{{ route('login') }}" class="font-medium text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-100">
                {{ __('demo.sign_in') }}
            </a>
            <a href="{{ route('privacy') }}" class="font-medium text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-100">
                {{ __('privacy.title') }}
            </a>
        </div>
    </div>
</x-layouts.guest>
