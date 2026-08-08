{{--
    S4 draft editor (FR-4.3–4.6).

    The stream is consumed in the browser rather than through Livewire: the
    endpoint answers text/event-stream, and a Livewire round trip per token
    would defeat the point. EventSource cannot be used because the contract is a
    POST (§6.5), so the frames are read off a fetch() body and parsed here.

    Nothing in this panel sends anything. Approval and sending land in 3.6.
--}}
<div
    class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900"
    x-data="draftEditor({
        url: @js(route('tickets.drafts.stream', $ticket)),
        initialText: @js($draft?->draft_text ?? ''),
        initialGrounded: @js($draft?->grounded ?? true),
        initialCitations: @js($citations),
        hasDraft: @js($draft !== null),
        strings: @js([
            'forbidden' => __('workspace.draft.error_forbidden'),
            'generic' => __('workspace.draft.error_generic'),
            'retryable' => __('workspace.draft.error_retryable'),
        ]),
    })"
>
    <div class="mb-3 flex items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                {{ __('workspace.draft.title') }}
            </h2>
            {{-- FR-4.4 made visible: the reply follows the ticket, not the articles. --}}
            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                {{ $draftLanguage !== null
                    ? __('workspace.draft.language', ['language' => $draftLanguage])
                    : __('workspace.draft.language_unknown') }}
            </p>
        </div>

        <button
            type="button"
            x-on:click="generate()"
            x-bind:disabled="streaming"
            class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
        >
            <span x-show="!streaming">
                <span x-show="!hasDraft">{{ __('workspace.draft.generate') }}</span>
                <span x-show="hasDraft" x-cloak>{{ __('workspace.draft.regenerate') }}</span>
            </span>
            <span x-show="streaming" x-cloak>{{ __('workspace.draft.streaming') }}</span>
        </button>
    </div>

    {{-- FR-4.6: nothing relevant was retrieved, so the draft is unverified. --}}
    <div
        x-show="hasDraft && !grounded"
        x-cloak
        class="mb-3 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
    >
        <span class="font-semibold">{{ __('workspace.draft.ungrounded_title') }}</span>
        {{ __('workspace.draft.ungrounded_body') }}
    </div>

    <div
        x-show="error"
        x-cloak
        class="mb-3 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200"
    >
        <span x-text="error"></span>
    </div>

    <label for="draft-body" class="sr-only">{{ __('workspace.draft.body') }}</label>
    <textarea
        id="draft-body"
        x-model="text"
        rows="12"
        placeholder="{{ __('workspace.draft.placeholder') }}"
        class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950"
    ></textarea>

    {{-- Citations (FR-4.3): what the model was given, in rank order. --}}
    <div x-show="citations.length > 0" x-cloak class="mt-3">
        <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
            {{ __('workspace.draft.citations') }}
        </h3>
        <ul class="space-y-1 text-sm">
            <template x-for="(citation, index) in citations" x-bind:key="citation.id">
                <li class="flex items-baseline justify-between gap-2">
                    <span>
                        <span class="text-gray-400" x-text="(index + 1) + '.'"></span>
                        <span x-text="citation.title"></span>
                    </span>
                    <span class="shrink-0 text-xs text-gray-400" x-text="citation.score"></span>
                </li>
            </template>
        </ul>
    </div>

    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">{{ __('workspace.draft.hitl_note') }}</p>
</div>
