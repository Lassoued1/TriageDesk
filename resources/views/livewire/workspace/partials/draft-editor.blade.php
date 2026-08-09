{{--
    S4 draft editor (FR-4.3–4.6).

    The stream is consumed in the browser rather than through Livewire: the
    endpoint answers text/event-stream, and a Livewire round trip per token
    would defeat the point. EventSource cannot be used because the contract is a
    POST (§6.5), so the frames are read off a fetch() body and parsed here.

    Submitting the form is the approval (FR-4.5). The server records the
    authenticated agent as sent_by; nothing here can send on its own.
--}}
<div
    class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900"
    x-data="draftEditor({
        url: @js(route('tickets.drafts.stream', $ticket)),
        initialText: @js($draft?->draft_text ?? ''),
        initialGrounded: @js($draft?->grounded ?? true),
        initialCitations: @js($citations),
        hasDraft: @js($draft !== null),
        draftId: @js($draft?->id),
        canned: @js($cannedResponses),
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

    @if (session('reply-sent'))
        <div class="mb-3 rounded-md border border-green-300 bg-green-50 px-3 py-2 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-200">
            {{ session('reply-sent') }}
        </div>
    @endif

    <div
        x-show="error"
        x-cloak
        class="mb-3 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200"
    >
        <span x-text="error"></span>
    </div>

    {{-- The send form. Submitting it is the approval (FR-4.5): the server
         records the authenticated agent as sent_by, and nothing else can. --}}
    <form method="POST" action="{{ route('tickets.reply', $ticket) }}">
        @csrf
        <input type="hidden" name="draft_id" x-bind:value="draftId">

        {{-- Canned responses (FR-3.4): appended, never replacing, so picking
             one cannot wipe a draft the agent has already edited. --}}
        <template x-if="canned.length > 0">
            <label class="mb-2 block">
                <span class="sr-only">{{ __('workspace.draft.canned') }}</span>
                <select
                    x-on:change="insertCanned($event.target.value); $event.target.value = ''"
                    class="block rounded-md border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950"
                >
                    <option value="">{{ __('workspace.draft.canned') }}</option>
                    <template x-for="(snippet, index) in canned" x-bind:key="index">
                        <option x-bind:value="index" x-text="snippet.title"></option>
                    </template>
                </select>
            </label>
        </template>

        <label for="draft-body" class="sr-only">{{ __('workspace.draft.body') }}</label>
        <textarea
            id="draft-body"
            name="body"
            x-model="text"
            rows="12"
            required
            placeholder="{{ __('workspace.draft.placeholder') }}"
            class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950"
        ></textarea>

        @error('body')
            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror

        <button
            type="submit"
            x-bind:disabled="streaming || text.trim() === ''"
            class="mt-3 rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-50"
        >
            {{ __('workspace.draft.send') }}
        </button>
    </form>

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
