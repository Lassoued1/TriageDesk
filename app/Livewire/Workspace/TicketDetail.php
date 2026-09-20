<?php

declare(strict_types=1);

namespace App\Livewire\Workspace;

use App\Enums\Capability;
use App\Enums\MessageKind;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Jobs\TriageTicket;
use App\Models\CannedResponse;
use App\Models\DraftCitation;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TicketWorkflow;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Lang;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * S4 ticket detail (FR-3.2 / FR-3.5): conversation thread, triage panel, activity
 * log, plus status change, assignment and internal notes. Viewing needs
 * ViewTickets (guests included, read-only); every mutation needs
 * ChangeStatusOrAssign (§6.7) and is enforced server-side.
 */
#[Layout('components.layouts.app')]
final class TicketDetail extends Component
{
    use AuthorizesRequests;

    public Ticket $ticket;

    public string $statusValue = '';

    public string $assigneeId = '';

    #[Validate('required|string|max:5000')]
    public string $note = '';

    public function mount(Ticket $ticket): void
    {
        $this->ticket = $ticket;
        $this->statusValue = $ticket->status->value;
        $this->assigneeId = (string) ($ticket->assignee_id ?? '');
    }

    public function updatedStatusValue(string $value): void
    {
        $this->authorize(Capability::ChangeStatusOrAssign->value);

        $target = TicketStatus::tryFrom($value);

        if ($target === null) {
            return;
        }

        app(TicketWorkflow::class)->transition($this->ticket, $target, $this->actor());
    }

    public function updatedAssigneeId(string $value): void
    {
        $this->authorize(Capability::ChangeStatusOrAssign->value);

        $assignee = $value === '' ? null : User::find($value);

        app(TicketWorkflow::class)->assign($this->ticket, $assignee, $this->actor());
    }

    public function assignToMe(): void
    {
        $this->authorize(Capability::ChangeStatusOrAssign->value);

        $me = $this->actor();
        app(TicketWorkflow::class)->assign($this->ticket, $me, $me);
        $this->assigneeId = (string) $me->id;
    }

    /**
     * Re-run triage by hand, e.g. after the customer added details (FR-2.5).
     * The job is idempotent: it replaces the labels and writes a fresh
     * triage_results row plus a new ai_calls entry (TC-TRI-06).
     */
    public function rerunTriage(): void
    {
        $this->authorize(Capability::RerunTriage->value);

        $actor = $this->actor();

        $this->ticket->activities()->create([
            'user_id' => $actor->id,
            'event' => 'triage_rerun',
            'payload' => [],
        ]);

        TriageTicket::dispatch($this->ticket->id);

        $this->ticket->refresh();

        session()->flash('triage-rerun', __('workspace.detail.triage_rerun_queued'));
    }

    public function addNote(): void
    {
        $this->authorize(Capability::ChangeStatusOrAssign->value);
        $this->validate();

        $this->ticket->messages()->create([
            'kind' => MessageKind::InternalNote,
            'author_id' => $this->actor()->id,
            'body_text' => $this->note,
        ]);

        $this->note = '';
    }

    public function render(): View
    {
        // The draft panel is seeded server-side so a reload shows the last
        // draft and its citations; live updates arrive over SSE, not Livewire.
        $draft = $this->ticket->latestReplyDraft()->with('citations')->first();

        return view('livewire.workspace.ticket-detail', [
            'draft' => $draft,
            'draftLanguage' => $this->draftLanguage(),
            'cannedResponses' => $this->cannedResponses(),
            'citations' => $draft?->citations->map(fn (DraftCitation $citation): array => [
                'id' => (string) $citation->article_id,
                'title' => $citation->article_title,
                'score' => round($citation->score, 3),
            ])->all() ?? [],
            'messages' => $this->ticket->messages()->with(['author', 'attachments'])->oldest()->get(),
            'activities' => $this->ticket->activities()->with('user')->latest()->get(),
            'statuses' => TicketStatus::cases(),
            'agents' => User::query()
                ->whereIn('role', [UserRole::Admin->value, UserRole::Agent->value])
                ->orderBy('name')
                ->get(),
        ])
            // The subject, not "Ticket": an agent working five tickets at once
            // picks the right tab from the title alone.
            ->title($this->ticket->subject);
    }

    /**
     * Snippets offered in the reply editor (FR-3.4), narrowed to the ticket's
     * language when there is anything written in it.
     *
     * The fallback matters: filtering strictly would leave a German ticket with
     * an empty picker, which is worse than offering an English snippet the
     * agent can adapt.
     *
     * @return list<array{title: string, body: string}>
     */
    private function cannedResponses(): array
    {
        $all = CannedResponse::query()->orderBy('title')->get();
        $matching = $all->where('locale.value', $this->ticket->language);

        $offered = $matching->isNotEmpty() ? $matching : $all;

        $snippets = [];

        foreach ($offered as $canned) {
            $snippets[] = ['title' => $canned->title, 'body' => $canned->body];
        }

        return $snippets;
    }

    /**
     * The language the draft will be written in (FR-4.4), named for the agent
     * so the rule is visible before they click rather than only afterwards.
     *
     * Triage can return any ISO 639-1 code, not just the two the UI ships in,
     * so an unknown code is shown as the code itself rather than as a missing
     * translation key.
     */
    private function draftLanguage(): ?string
    {
        $code = $this->ticket->language;

        if ($code === null) {
            return null;
        }

        $key = 'workspace.language.'.$code;

        return Lang::has($key) ? __($key) : mb_strtoupper($code);
    }

    private function actor(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
