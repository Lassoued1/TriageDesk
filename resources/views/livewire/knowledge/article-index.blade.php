<div>
    <div class="mb-6 flex items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">{{ __('articles.title') }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ trans_choice('articles.subtitle', $publishedCount) }}
            </p>
        </div>
        <a
            href="{{ route('articles.create') }}"
            wire:navigate
            class="shrink-0 rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500"
        >
            {{ __('articles.new') }}
        </a>
    </div>

    @if (session('articles-status'))
        <div class="mb-4 rounded-md border border-green-300 bg-green-50 px-3 py-2 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-200">
            {{ session('articles-status') }}
        </div>
    @endif

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <label class="flex-1 min-w-56">
            <span class="mb-1 block text-sm font-medium">{{ __('articles.filters.search') }}</span>
            <input
                wire:model.live.debounce.300ms="search"
                type="search"
                placeholder="{{ __('articles.filters.search_placeholder') }}"
                class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950"
            />
        </label>

        <label>
            <span class="mb-1 block text-sm font-medium">{{ __('articles.filters.state') }}</span>
            <select wire:model.live="state" class="block rounded-md border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950">
                <option value="">{{ __('articles.filters.all') }}</option>
                <option value="published">{{ __('articles.state.published') }}</option>
                <option value="draft">{{ __('articles.state.draft') }}</option>
            </select>
        </label>
    </div>

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
        <table class="w-full text-sm">
            <thead class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500 dark:border-gray-800 dark:text-gray-400">
                <tr>
                    <th class="px-4 py-3 font-semibold">{{ __('articles.fields.title') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('articles.fields.state') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('articles.fields.updated') }}</th>
                    <th class="px-4 py-3"><span class="sr-only">{{ __('articles.fields.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($articles as $article)
                    <tr wire:key="article-{{ $article->id }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('articles.edit', $article) }}" wire:navigate class="font-medium hover:underline">
                                {{ $article->title }}
                            </a>
                            <span class="block text-xs text-gray-400">{{ $article->slug }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <button
                                wire:click="togglePublished('{{ $article->id }}')"
                                type="button"
                                title="{{ $article->published ? __('articles.actions.unpublish') : __('articles.actions.publish') }}"
                                @class([
                                    'rounded-full px-2.5 py-1 text-xs font-medium',
                                    'bg-green-100 text-green-800 hover:bg-green-200 dark:bg-green-950/50 dark:text-green-300' => $article->published,
                                    'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-400' => ! $article->published,
                                ])
                            >
                                {{ $article->published ? __('articles.state.published') : __('articles.state.draft') }}
                            </button>
                        </td>
                        <td class="px-4 py-3 text-gray-500 dark:text-gray-400">
                            {{ $article->updated_at?->diffForHumans() }}
                            @if ($article->updatedBy)
                                <span class="block text-xs">{{ $article->updatedBy->name }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('articles.edit', $article) }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">
                                {{ __('articles.actions.edit') }}
                            </a>
                            <button
                                wire:click="delete('{{ $article->id }}')"
                                wire:confirm="{{ __('articles.actions.delete_confirm') }}"
                                type="button"
                                class="ml-3 text-xs font-medium text-red-600 hover:text-red-500 dark:text-red-400"
                            >
                                {{ __('articles.actions.delete') }}
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-10 text-center text-gray-400 dark:text-gray-600">
                            {{ __('articles.empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">{{ __('articles.grounding_help') }}</p>
</div>
