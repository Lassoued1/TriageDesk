<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ActivityLogFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * §6.4 activity_log — audit trail: every status and assignment change is
 * logged (FR-3.5), shown on the ticket detail (FR-3.2).
 *
 * @property string $id
 * @property string $ticket_id
 * @property string|null $user_id
 * @property string $event
 * @property array<string, mixed>|null $payload
 */
final class ActivityLog extends Model
{
    /** @use HasFactory<ActivityLogFactory> */
    use HasFactory, HasUlids;

    /** @var string */
    protected $table = 'activity_log';

    /** @var list<string> */
    protected $fillable = [
        'ticket_id',
        'user_id',
        'event',
        'payload',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
