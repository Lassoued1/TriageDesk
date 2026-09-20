<?php

declare(strict_types=1);

namespace App\Livewire\Knowledge;

use App\Enums\Capability;
use App\Models\Article;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * S6 articles — the list half (FR-4.1). Shows the whole corpus, published and
 * draft alike, with the publish flag switchable inline: publishing is the single
 * act that puts an article in front of the model, so it belongs where the state
 * is visible rather than buried in the editor.
 *
 * Managing articles is an agent capability, not an admin one (§6.7).
 */
#[Layout('components.layouts.app')]
final class ArticleIndex extends Component
{
    use AuthorizesRequests;

    #[Url]
    public string $search = '';

    /** Empty = all; otherwise `published` or `draft`. */
    #[Url]
    public string $state = '';

    public function mount(): void
    {
        $this->authorize(Capability::ManageArticles->value);
    }

    /**
     * Publishing or retiring an article changes what retrieval can see; existing
     * drafts keep their citations, since those are snapshots of what was used.
     */
    public function togglePublished(string $articleId): void
    {
        $this->authorize(Capability::ManageArticles->value);

        $article = Article::find($articleId);

        $article?->update([
            'published' => ! $article->published,
            'updated_by' => auth()->id(),
        ]);
    }

    public function delete(string $articleId): void
    {
        $this->authorize(Capability::ManageArticles->value);

        Article::find($articleId)?->delete();

        session()->flash('articles-status', __('articles.deleted'));
    }

    public function render(): View
    {
        $query = Article::query()->with('updatedBy')->latest('updated_at');

        if ($this->search !== '') {
            // A plain prefix match on the title: this is the editor's find-my-article
            // box, not retrieval — relevance ranking belongs to the draft pipeline.
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $this->search).'%';

            /** @param Builder<Article> $matches */
            $query->where(function (Builder $matches) use ($term): void {
                $matches->where('title', 'ilike', $term)->orWhere('slug', 'ilike', $term);
            });
        }

        if ($this->state !== '') {
            $query->where('published', $this->state === 'published');
        }

        return view('livewire.knowledge.article-index', [
            'articles' => $query->get(),
            'publishedCount' => Article::query()->published()->count(),
        ])
            ->title(__('articles.title'));
    }
}
