<x-layouts.guest :title="__('privacy.title')">
    <article class="w-full max-w-2xl space-y-6 text-sm leading-relaxed">
        <header>
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('privacy.title') }}</h1>
            <p class="mt-2 text-gray-600 dark:text-gray-400">{{ __('privacy.intro') }}</p>
        </header>

        @foreach (['collected', 'purpose', 'ai', 'retention', 'rights', 'hosting'] as $section)
            <section>
                <h2 class="text-base font-semibold">{{ __('privacy.'.$section.'.title') }}</h2>
                <p class="mt-1 text-gray-600 dark:text-gray-400">
                    {{ __('privacy.'.$section.'.body', ['days' => $retentionDays]) }}
                </p>
            </section>
        @endforeach

        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('privacy.demo_note') }}</p>

        <div class="flex gap-4 text-sm">
            <a href="{{ route('contact') }}" class="font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">
                {{ __('privacy.back_to_contact') }}
            </a>
        </div>
    </article>
</x-layouts.guest>
