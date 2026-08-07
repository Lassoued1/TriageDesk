<?php

declare(strict_types=1);

namespace App\Models;

use App\Retrieval\RetrievalResult;
use Database\Factories\ReplyDraftFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * §6.4 reply_drafts — an AI draft and, once approved, what the agent actually
 * sent (FR-4.5 / FR-4.7).
 *
 * `sent_by` is the HITL approver: null while the draft is unsent, and required
 * by a database check constraint the moment `sent_text` is written
 * (invariant #1).
 *
 * @property string $id
 * @property string $ticket_id
 * @property string|null $ai_call_id
 * @property string $draft_text
 * @property string|null $sent_text
 * @property float|null $similarity
 * @property bool $grounded
 * @property string|null $sent_by
 * @property string|null $sent_message_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class ReplyDraft extends Model
{
    /** @use HasFactory<ReplyDraftFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'ticket_id',
        'ai_call_id',
        'draft_text',
        'sent_text',
        'similarity',
        'grounded',
        'sent_by',
        'sent_message_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'similarity' => 'float',
            'grounded' => 'boolean',
        ];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<AiCall, $this> */
    public function aiCall(): BelongsTo
    {
        return $this->belongsTo(AiCall::class, 'ai_call_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return HasMany<DraftCitation, $this> */
    public function citations(): HasMany
    {
        return $this->hasMany(DraftCitation::class)->orderBy('rank');
    }

    /**
     * Persist what grounded this draft (FR-4.2) and set the flag the ungrounded
     * banner reads (FR-4.6). Replaces any previous set, so regenerating a draft
     * cannot leave stale citations attached to it.
     */
    public function recordCitations(RetrievalResult $result): void
    {
        $this->citations()->delete();

        foreach ($result->hits as $hit) {
            $this->citations()->create([
                'article_id' => $hit->article->id,
                'article_title' => $hit->article->title,
                'rank' => $hit->rank,
                'score' => $hit->score,
            ]);
        }

        $this->update(['grounded' => $result->grounded()]);
    }
}
