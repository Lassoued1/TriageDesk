<?php

declare(strict_types=1);

namespace App\Livewire\Knowledge;

use App\Enums\Capability;
use App\Models\Article;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * S6 articles — the markdown editor (FR-4.1), used for both creation and edit.
 *
 * The body is stored as markdown and never as HTML: the model is grounded in the
 * source text (§4.4) and the browser only ever sees a rendered preview, so what
 * an agent writes is exactly what the retrieval corpus contains.
 */
#[Layout('components.layouts.app')]
final class ArticleEditor extends Component
{
    use AuthorizesRequests;

    public ?string $articleId = null;

    public string $title = '';

    public string $slug = '';

    public string $bodyMd = '';

    public bool $published = false;

    /** Stops the title from overwriting a slug the agent typed by hand. */
    public bool $slugLocked = false;

    public function mount(?Article $article = null): void
    {
        $this->authorize(Capability::ManageArticles->value);

        if ($article?->exists !== true) {
            return;
        }

        $this->articleId = $article->id;
        $this->title = $article->title;
        $this->slug = $article->slug;
        $this->bodyMd = $article->body_md;
        $this->published = $article->published;
        // An existing slug is part of the article's identity; never re-derive it.
        $this->slugLocked = true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'slug' => [
                'required', 'string', 'max:200', 'alpha_dash',
                Rule::unique('articles', 'slug')->ignore($this->articleId),
            ],
            'bodyMd' => ['required', 'string'],
            'published' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'title' => __('articles.fields.title'),
            'slug' => __('articles.fields.slug'),
            'bodyMd' => __('articles.fields.body'),
        ];
    }

    public function updatedTitle(): void
    {
        if (! $this->slugLocked) {
            $this->slug = Str::slug($this->title);
        }
    }

    public function updatedSlug(): void
    {
        $this->slugLocked = true;
    }

    /**
     * The preview is rendered server-side from the stored markdown with raw HTML
     * escaped: articles are staff-authored, but they end up in a page an agent
     * reads, so the editor is not a place to trust input.
     */
    #[Computed]
    public function preview(): string
    {
        if (trim($this->bodyMd) === '') {
            return '';
        }

        return Str::markdown($this->bodyMd, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);
    }

    public function save(): void
    {
        $this->authorize(Capability::ManageArticles->value);

        $validated = $this->validate();

        $attributes = [
            'title' => $validated['title'],
            'slug' => $validated['slug'],
            'body_md' => $validated['bodyMd'],
            'published' => $this->published,
            'updated_by' => auth()->id(),
        ];

        if ($this->articleId === null) {
            $this->articleId = Article::create($attributes)->id;
        } else {
            Article::findOrFail($this->articleId)->update($attributes);
        }

        $this->slugLocked = true;

        session()->flash('articles-status', __('articles.saved'));

        $this->redirectRoute('articles.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.knowledge.article-editor')
            ->title($this->articleId === null ? __('articles.new') : $this->title);
    }
}
