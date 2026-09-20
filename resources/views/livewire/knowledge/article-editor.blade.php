<div>
    <div class="mb-6 flex items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                {{ $articleId === null ? __('articles.editor.new_title') : __('articles.editor.edit_title') }}
            </h1>
            <p class="mt-1 text-sm text-ink-soft">{{ __('articles.editor.subtitle') }}</p>
        </div>
        <a href="{{ route('articles.index') }}" wire:navigate class="shrink-0 text-sm font-medium text-ink-soft hover:text-ink">
            {{ __('articles.editor.back') }}
        </a>
    </div>

    <form wire:submit="save">
        <div class="rounded-xl border border-line bg-card p-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ __('articles.fields.title') }}</span>
                    <input
                        wire:model.live.debounce.300ms="title"
                        type="text"
                        class="block w-full rounded-md border border-control px-3 py-2 text-sm bg-field"
                    />
                    @error('title')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </label>

                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ __('articles.fields.slug') }}</span>
                    <input
                        wire:model="slug"
                        type="text"
                        class="block w-full rounded-md border border-control px-3 py-2 font-mono text-sm bg-field"
                    />
                    <span class="mt-1 block text-xs text-ink-soft">{{ __('articles.fields.slug_help') }}</span>
                    @error('slug')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </label>
            </div>

            <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ __('articles.fields.body') }}</span>
                    <textarea
                        wire:model.live.debounce.400ms="bodyMd"
                        rows="18"
                        class="block w-full rounded-md border border-control px-3 py-2 font-mono text-sm bg-field"
                        placeholder="{{ __('articles.fields.body_placeholder') }}"
                    ></textarea>
                    @error('bodyMd')
                        <p class="mt-1 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </label>

                <div>
                    <span class="mb-1 block text-sm font-medium">{{ __('articles.editor.preview') }}</span>
                    {{-- Styled with arbitrary variants rather than @tailwindcss/typography: one
                         preview pane does not justify another build dependency. --}}
                    <div class="h-[28.5rem] overflow-y-auto rounded-md border border-line bg-raised px-3 py-2 text-sm leading-relaxed [&_a]:text-accent [&_a]:underline [&_code]:rounded [&_code]:bg-track [&_code]:px-1 [&_code]:py-0.5 [&_code]:font-mono [&_code]:text-xs [&_h1]:mt-4 [&_h1]:mb-2 [&_h1]:text-lg [&_h1]:font-semibold [&_h2]:mt-4 [&_h2]:mb-2 [&_h2]:text-base [&_h2]:font-semibold [&_h3]:mt-3 [&_h3]:mb-1 [&_h3]:font-semibold [&_li]:my-0.5 [&_ol]:my-2 [&_ol]:list-decimal [&_ol]:pl-5 [&_p]:my-2 [&_pre]:my-2 [&_pre]:overflow-x-auto [&_pre]:rounded [&_pre]:bg-track [&_pre]:p-2 [&_ul]:my-2 [&_ul]:list-disc [&_ul]:pl-5">
                        @if ($this->preview === '')
                            <p class="text-sm text-ink-soft">{{ __('articles.editor.preview_empty') }}</p>
                        @else
                            {!! $this->preview !!}
                        @endif
                    </div>
                </div>
            </div>

            <label class="mt-4 flex items-start gap-2">
                <input wire:model="published" type="checkbox" class="mt-0.5 rounded border-control" />
                <span class="text-sm">
                    <span class="font-medium">{{ __('articles.fields.published') }}</span>
                    <span class="block text-xs text-ink-soft">{{ __('articles.fields.published_help') }}</span>
                </span>
            </label>

            <div class="mt-4 flex items-center gap-3">
                <button type="submit" class="rounded-md bg-accent px-4 py-2 text-sm font-medium text-accent-on hover:bg-accent-hover">
                    {{ __('articles.editor.save') }}
                </button>
                <a href="{{ route('articles.index') }}" wire:navigate class="text-sm text-ink-soft hover:text-ink">
                    {{ __('articles.editor.cancel') }}
                </a>
            </div>
        </div>
    </form>
</div>
