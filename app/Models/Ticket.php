<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Sentiment;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Observers\TicketObserver;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * §6.4 tickets — the aggregate root. Triage fields (priority, language,
 * sentiment, summary, category) stay null until triage applies them; intake
 * never depends on the AI succeeding (invariant #2, FR-1.5).
 *
 * @property string $id
 * @property string $subject
 * @property TicketStatus $status
 * @property TicketPriority|null $priority
 * @property string|null $category_id
 * @property string|null $assignee_id
 * @property string $requester_name
 * @property string $requester_email
 * @property string|null $language
 * @property Sentiment|null $sentiment
 * @property string|null $summary
 * @property bool $needs_manual_triage
 * @property Carbon|null $sla_due_at
 * @property Carbon|null $first_response_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $closed_at
 */
#[ObservedBy(TicketObserver::class)]
final class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'subject',
        'status',
        'priority',
        'category_id',
        'assignee_id',
        'requester_name',
        'requester_email',
        'language',
        'sentiment',
        'summary',
        'needs_manual_triage',
        'sla_due_at',
        'first_response_at',
        'resolved_at',
        'closed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
            'sentiment' => Sentiment::class,
            'needs_manual_triage' => 'boolean',
            'sla_due_at' => 'datetime',
            'first_response_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return HasMany<ActivityLog, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /** @return HasMany<ReplyDraft, $this> */
    public function replyDrafts(): HasMany
    {
        return $this->hasMany(ReplyDraft::class);
    }

    /**
     * The draft the agent is currently working from (S4).
     *
     * @return HasOne<ReplyDraft, $this>
     */
    public function latestReplyDraft(): HasOne
    {
        return $this->hasOne(ReplyDraft::class)->latestOfMany();
    }

    /** @return HasMany<TriageResult, $this> */
    public function triageResults(): HasMany
    {
        return $this->hasMany(TriageResult::class);
    }

    /**
     * The most recent triage run — what the manual queue (S5) explains itself
     * with: the outcome and, for a low-confidence run, the scores.
     *
     * @return HasOne<TriageResult, $this>
     */
    public function latestTriageResult(): HasOne
    {
        return $this->hasOne(TriageResult::class)->latestOfMany();
    }
}
