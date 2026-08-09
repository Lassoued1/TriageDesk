{{-- Locale switch (FR-6.3). Each locale names itself in its own language: a
     French visitor looking for their language should not have to recognise the
     English word for it. --}}
<div class="flex items-center gap-1">
    @foreach (\App\Enums\Locale::cases() as $locale)
        @if ($locale->value === app()->getLocale())
            <span
                @class([
                    'rounded px-2 py-1 text-xs font-medium',
                    'bg-gray-200 text-gray-900 dark:bg-gray-800 dark:text-gray-100',
                ])
                aria-current="true"
            >{{ __('auth.locale.'.$locale->value) }}</span>
        @else
            <form method="POST" action="{{ route('locale.switch', $locale->value) }}">
                @csrf
                <button
                    type="submit"
                    class="rounded px-2 py-1 text-xs font-medium text-gray-500 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-100"
                    lang="{{ $locale->value }}"
                >{{ __('auth.locale.'.$locale->value) }}</button>
            </form>
        @endif
    @endforeach
</div>
