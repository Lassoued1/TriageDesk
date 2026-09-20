<div>
    <div class="mb-6 flex items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">{{ __('articles.title') }}</h1>
            <p class="mt-1 text-sm text-ink-soft">
                {{ trans_choice('articles.subtitle', $publishedCount) }}
            </p>
        </div>
        <a
            href="{{ route('articles.create') }}"
            wire:navigate
            class="shrink-0 rounded-md bg-accent px-4 py-2 text-sm font-medium text-accent-on hover:bg-accent-hover"
        >
            {{ __('articles.new') }}
        </a>
    </div>

    @if (session('articles-status'))
        <div class="mb-4 rounded-md border border-ok-line bg-ok-bg px-3 py-2 text-sm text-ok">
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
                class="block w-full rounded-md border border-control px-3 py-2 text-sm bg-field"
            />
        </label>

        <label>
            <span class="mb-1 block text-sm font-medium">{{ __('articles.filters.state') }}</span>
            <select wire:model.live="state" class="block rounded-md border border-control px-3 py-2 text-sm bg-field">
                <option value="">{{ __('articles.filters.all') }}</option>
                <option value="published">{{ __('articles.state.published') }}</option>
                <option value="draft">{{ __('articles.state.draft') }}</option>
            </select>
        </label>
    </div>

    <div class="overflow-hidden rounded-xl border border-line bg-card">
        <table class="w-full text-sm">
            <thead class="border-b border-line text-left text-xs uppercase tracking-wide text-ink-soft">
                <tr>
                    <th class="px-4 py-3 font-semibold">{{ __('articles.fields.title') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('articles.fields.state') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('articles.fields.updated') }}</th>
                    <th class="px-4 py-3"><span class="sr-only">{{ __('articles.fields.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($articles as $article)
                    <tr wire:key="article-{{ $article->id }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('articles.edit', $article) }}" wire:navigate class="font-medium hover:underline">
                                {{ $article->title }}
                            </a>
                            <span class="block text-xs text-ink-soft">{{ $article->slug }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <button
                                wire:click="togglePublished('{{ $article->id }}')"
                                type="button"
                                title="{{ $article->published ? __('articles.actions.unpublish') : __('articles.actions.publish') }}"
                                @class([
                                    'rounded-full px-2.5 py-1 text-xs font-medium',
                                    'bg-ok-bg text-ok hover:bg-ok-bg' => $article->published,
                                    'bg-raised text-ink-soft hover:bg-raised' => ! $article->published,
                                ])
                            >
                                {{ $article->published ? __('articles.state.published') : __('articles.state.draft') }}
                            </button>
                        </td>
                        <td class="px-4 py-3 text-ink-soft">
                            {{ $article->updated_at?->diffForHumans() }}
                            @if ($article->updatedBy)
                                <span class="block text-xs">{{ $article->updatedBy->name }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('articles.edit', $article) }}" wire:navigate class="text-xs font-medium text-accent hover:text-accent-hover">
                                {{ __('articles.actions.edit') }}
                            </a>
                            <button
                                wire:click="delete('{{ $article->id }}')"
                                wire:confirm="{{ __('articles.actions.delete_confirm') }}"
                                type="button"
                                class="ml-3 text-xs font-medium text-danger hover:text-danger"
                            >
                                {{ __('articles.actions.delete') }}
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-10 text-center text-ink-soft">
                            {{ __('articles.empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-3 text-xs text-ink-soft">{{ __('articles.grounding_help') }}</p>
</div>
