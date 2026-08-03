<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TriageOutcome;
use Database\Factories\TriageResultFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * §6.4 triage_results — the audit record of one triage run (FR-2.1/2.2/2.3).
 * Written for every run, including failures; only `applied` runs also write
 * labels onto the ticket.
 *
 * @property string $id
 * @property string $ticket_id
 * @property string|null $ai_call_id
 * @property string|null $category_value
 * @property string|null $category_confidence
 * @property string|null $priority_value
 * @property string|null $priority_confidence
 * @property string|null $sentiment_value
 * @property string|null $sentiment_confidence
 * @property string|null $language_value
 * @property string|null $language_confidence
 * @property string|null $summary
 * @property string|null $min_confidence
 * @property TriageOutcome $outcome
 */
final class TriageResult extends Model
{
    /** @use HasFactory<TriageResultFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'ticket_id',
        'ai_call_id',
        'category_value',
        'category_confidence',
        'priority_value',
        'priority_confidence',
        'sentiment_value',
        'sentiment_confidence',
        'language_value',
        'language_confidence',
        'summary',
        'min_confidence',
        'outcome',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'outcome' => TriageOutcome::class,
            'category_confidence' => 'decimal:3',
            'priority_confidence' => 'decimal:3',
            'sentiment_confidence' => 'decimal:3',
            'language_confidence' => 'decimal:3',
            'min_confidence' => 'decimal:3',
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
        return $this->belongsTo(AiCall::class);
    }
}
