<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DraftCitationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * §6.4 draft_citations — one retrieved article behind one draft (FR-4.2).
 *
 * `article_title` is a snapshot rather than a join: retiring an article must not
 * blank out the sources of a reply that was already sent.
 *
 * @property string $id
 * @property string $reply_draft_id
 * @property string|null $article_id
 * @property string $article_title
 * @property int $rank
 * @property float $score
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class DraftCitation extends Model
{
    /** @use HasFactory<DraftCitationFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'reply_draft_id',
        'article_id',
        'article_title',
        'rank',
        'score',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'score' => 'float',
        ];
    }

    /** @return BelongsTo<ReplyDraft, $this> */
    public function replyDraft(): BelongsTo
    {
        return $this->belongsTo(ReplyDraft::class);
    }

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
