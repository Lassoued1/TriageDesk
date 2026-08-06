<?php

declare(strict_types=1);

use App\Livewire\Knowledge\ArticleEditor;
use App\Livewire\Knowledge\ArticleIndex;
use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| TC-DRA-01 — help-centre articles (FR-4.1)
|--------------------------------------------------------------------------
|
| S6 CRUD plus the two guarantees the drafting pipeline depends on: only
| published articles are retrievable, and the weighted tsvector Postgres
| generates is really there (the retrieval half of TC-DRA-01 lands with the
| retrieval service, FR-4.2). Runs on Postgres — the generated column is the
| point, so it cannot be faked.
|
*/

uses(RefreshDatabase::class);

it('creates an article from the editor (TC-DRA-01, FR-4.1)', function () {
    $agent = User::factory()->create();

    Livewire::actingAs($agent)
        ->test(ArticleEditor::class)
        ->set('title', 'How to download an invoice')
        ->set('bodyMd', "## Invoices\n\nOpen **Billing** and click download.")
        ->set('published', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('articles.index'));

    $article = Article::sole();
    expect($article->title)->toBe('How to download an invoice')
        ->and($article->slug)->toBe('how-to-download-an-invoice')
        ->and($article->body_md)->toContain('**Billing**')
        ->and($article->published)->toBeTrue()
        ->and($article->updated_by)->toBe($agent->id);
});

it('derives the slug from the title but lets the agent override it (FR-4.1)', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(ArticleEditor::class)
        ->set('title', 'Réinitialiser son mot de passe')
        ->assertSet('slug', 'reinitialiser-son-mot-de-passe')
        ->set('slug', 'password-reset')
        ->set('title', 'Reset your password')
        ->assertSet('slug', 'password-reset')
        ->set('bodyMd', 'Use the reset link.')
        ->call('save')
        ->assertHasNoErrors();

    expect(Article::sole()->slug)->toBe('password-reset');
});

it('rejects an empty body and a duplicate slug (FR-4.1)', function () {
    Article::factory()->create(['slug' => 'refund-policy']);

    Livewire::actingAs(User::factory()->create())
        ->test(ArticleEditor::class)
        ->set('title', 'Refund policy')
        ->set('slug', 'refund-policy')
        ->set('bodyMd', '')
        ->call('save')
        ->assertHasErrors(['slug', 'bodyMd']);

    expect(Article::count())->toBe(1);
});

it('edits an existing article without re-deriving its slug (TC-DRA-01, FR-4.1)', function () {
    $article = Article::factory()->create([
        'title' => 'Refund policy',
        'slug' => 'refund-policy',
        'body_md' => 'Old text.',
    ]);
    $editor = User::factory()->create();

    Livewire::actingAs($editor)
        ->test(ArticleEditor::class, ['article' => $article])
        ->assertSet('title', 'Refund policy')
        ->assertSet('bodyMd', 'Old text.')
        ->set('title', 'Refund policy 2026')
        ->set('bodyMd', 'New text.')
        ->call('save')
        ->assertHasNoErrors();

    $article->refresh();
    expect($article->title)->toBe('Refund policy 2026')
        ->and($article->body_md)->toBe('New text.')
        // The slug is what citations point at — a title edit must not move it.
        ->and($article->slug)->toBe('refund-policy')
        ->and($article->updated_by)->toBe($editor->id)
        ->and(Article::count())->toBe(1);
});

it('publishes, unpublishes and deletes from the list (TC-DRA-01, FR-4.1)', function () {
    $article = Article::factory()->draft()->create();

    $component = Livewire::actingAs(User::factory()->create())
        ->test(ArticleIndex::class)
        ->call('togglePublished', $article->id);

    expect($article->fresh()?->published)->toBeTrue();

    $component->call('togglePublished', $article->id);
    expect($article->fresh()?->published)->toBeFalse();

    $component->call('delete', $article->id);
    expect(Article::count())->toBe(0);
});

it('filters the list by state and search term (FR-4.1)', function () {
    Article::factory()->create(['title' => 'Refund policy', 'slug' => 'refund-policy']);
    Article::factory()->draft()->create(['title' => 'SEPA mandates', 'slug' => 'sepa-mandates']);

    $component = Livewire::actingAs(User::factory()->create())->test(ArticleIndex::class);

    $component->set('state', 'published')
        ->assertSee('Refund policy')
        ->assertDontSee('SEPA mandates');

    $component->set('state', '')
        ->set('search', 'sepa')
        ->assertSee('SEPA mandates')
        ->assertDontSee('Refund policy');
});

it('exposes only published articles for grounding (TC-DRA-01, FR-4.1)', function () {
    Article::factory()->count(2)->create();
    Article::factory()->draft()->count(3)->create();

    // The scope retrieval must go through (FR-4.2): an unfinished article is
    // never allowed to reach the model's context.
    expect(Article::query()->published()->count())->toBe(2)
        ->and(Article::query()->published()->get()->every(fn (Article $a): bool => $a->published))->toBeTrue()
        ->and(Article::count())->toBe(5);
});

it('maintains a weighted search vector in Postgres (FR-4.1, groundwork for FR-4.2)', function () {
    $article = Article::factory()->create([
        'title' => 'Invoice download',
        'body_md' => 'Open the billing page to download a receipt.',
    ]);

    $vector = DB::table('articles')->where('id', $article->id)->value('search_vector');

    // Title terms carry weight A, body terms weight B — that ordering is what
    // makes a heading match outrank a passing mention when ranking (FR-4.2).
    expect($vector)->toBeString()
        ->and($vector)->toContain("'invoice':1A")
        ->and($vector)->toContain('B');

    // Generated, not stored by the app: editing the body rewrites the vector.
    $article->update(['body_md' => 'Contact support about a chargeback.']);

    $updated = DB::table('articles')->where('id', $article->id)->value('search_vector');
    expect($updated)->toBeString()
        ->and($updated)->toContain('chargeback')
        ->and($updated)->not->toContain('receipt');
});

it('escapes raw HTML in the markdown preview (FR-4.1)', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(ArticleEditor::class)
        ->set('bodyMd', "<script>alert('x')</script>\n\n**bold**")
        // Articles are staff-authored, but the preview is still rendered HTML in
        // an agent's browser: markdown is converted, embedded HTML never is.
        ->assertDontSee('<script>', escape: false)
        ->assertSee('&lt;script&gt;', escape: false)
        ->assertSee('<strong>bold</strong>', escape: false);
});

it('keeps guests out of the article screens (FR-4.1, §6.7)', function () {
    $guest = User::factory()->guest()->create();

    $this->actingAs($guest)->get(route('articles.index'))->assertForbidden();
    $this->actingAs($guest)->get(route('articles.create'))->assertForbidden();

    $this->actingAs(User::factory()->create())->get(route('articles.index'))->assertOk();
});
