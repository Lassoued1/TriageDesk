<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\TriageResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

/*
|--------------------------------------------------------------------------
| No screen renders a raw translation key (FR-6.3)
|--------------------------------------------------------------------------
|
| Key parity (TC-ADM-02) compares English against French, so a key missing from
| *both* is invisible to it — and that is exactly how `workspace.columns.sentiment`
| shipped, printed verbatim in the manual triage queue. Parity cannot catch it
| and a static scan cannot either: the label is built as
| `__('workspace.columns.'.$field)`, so the key only exists at render time.
|
| Rendering the page and looking is the only check that would have.
|
*/

uses(RefreshDatabase::class);

/**
 * The lang file names. A rendered key always starts with one of them, and no
 * ordinary sentence does.
 *
 * @var list<string>
 */
const LANG_GROUPS = ['workspace', 'dashboard', 'articles', 'auth', 'contact', 'demo', 'privacy', 'settings', 'validation'];

function assertNoRawKeys(TestResponse $response): void
{
    $html = $response->getContent() ?: '';

    // Text only. Livewire writes component names like `workspace.kanban-board`
    // into wire:snapshot attributes and inline scripts, which look exactly like
    // keys; a key that actually leaked is rendered as visible text, and that is
    // the difference worth encoding.
    $html = preg_replace('#<script\b[^>]*>.*?</script>#is', ' ', $html) ?? $html;
    $text = html_entity_decode(strip_tags($html));

    preg_match_all('/\b('.implode('|', LANG_GROUPS).')\.[a-z0-9_]+(\.[a-z0-9_]+)*\b/', $text, $matches);

    expect($matches[0])->toBe([], 'Unresolved translation key rendered to the page');
}

it('renders no raw key on the public screens (FR-6.3)', function (string $route) {
    assertNoRawKeys($this->get(route($route)));
})->with(['login', 'contact', 'privacy']);

it('renders no raw key on the workspace screens (FR-6.3)', function (string $route) {
    $agent = User::factory()->create(['role' => UserRole::Agent]);

    assertNoRawKeys($this->actingAs($agent)->get(route($route)));
})->with(['dashboard', 'board', 'tickets.index', 'articles.index']);

it('renders no raw key on the triage queue, labels and all (FR-6.3)', function () {
    // The screen that was broken: its confidence grid builds one label per
    // triage field, and a field whose key is missing prints the key.
    $ticket = Ticket::factory()->triaged()->needsManualTriage()->create();
    TriageResult::factory()->for($ticket)->create([
        'category_value' => 'billing',
        'priority_value' => 'P2',
        'sentiment_value' => 'negative',
        'language_value' => 'fr',
    ]);

    assertNoRawKeys($this->actingAs(User::factory()->create(['role' => UserRole::Agent]))->get(route('triage.queue')));
});

it('renders no raw key on a ticket with its draft editor (FR-6.3)', function () {
    $ticket = Ticket::factory()->triaged()->create();

    assertNoRawKeys(
        $this->actingAs(User::factory()->create(['role' => UserRole::Agent]))->get(route('tickets.show', $ticket))
    );
});

it('renders no raw key on the settings screen (FR-6.2)', function () {
    assertNoRawKeys(
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->get(route('settings'))
    );
});

it('catches a key the parity test cannot see (FR-6.3)', function () {
    // Both locales missing a key is a state parity reports as healthy. This is
    // the assertion that fails on it instead.
    $missing = __('workspace.columns.a_key_nobody_added');

    expect($missing)->toBe('workspace.columns.a_key_nobody_added')
        ->and(preg_match('/\b(workspace)\.[a-z0-9_]+(\.[a-z0-9_]+)*\b/', $missing))->toBe(1);
});
