<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * §6.4 articles — the help-centre knowledge base (FR-4.1).
 *
 * `search_vector` is a stored generated column maintained by Postgres; it is
 * deliberately absent from $fillable so nothing can attempt to write it.
 *
 * @property string $id
 * @property string $title
 * @property string $slug
 * @property string $body_md
 * @property bool $published
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'title',
        'slug',
        'body_md',
        'published',
        'updated_by',
    ];

    /**
     * The tsvector is an implementation detail of retrieval, never part of an
     * article's representation.
     *
     * @var list<string>
     */
    protected $hidden = [
        'search_vector',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'published' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Drafts this article has grounded (FR-4.2) — kept for the article's own
     * usefulness signal; the citations survive the article itself.
     *
     * @return HasMany<DraftCitation, $this>
     */
    public function citations(): HasMany
    {
        return $this->hasMany(DraftCitation::class);
    }

    /**
     * The only articles that may ground a reply draft (FR-4.1). Retrieval must
     * scope through this so an unfinished draft never reaches the model.
     *
     * @param  Builder<Article>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('published', true);
    }
}
