<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MessageKind;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * §6.4 messages — one thread entry. `author_id` null means the customer
 * wrote it; internal notes are never sent to the customer (FR-3.2).
 *
 * @property string $id
 * @property string $ticket_id
 * @property MessageKind $kind
 * @property string|null $author_id
 * @property string|null $from_email
 * @property string $body_text
 * @property string|null $body_html
 * @property string|null $message_id_header
 * @property string|null $in_reply_to
 */
final class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'ticket_id',
        'kind',
        'author_id',
        'from_email',
        'body_text',
        'body_html',
        'message_id_header',
        'in_reply_to',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => MessageKind::class,
        ];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * Messages that may reach the customer — everything except internal notes,
     * which are staff-only (FR-3.2). Outbound paths must scope through this so an
     * internal note can never be sent.
     *
     * @param  Builder<Message>  $query
     */
    public function scopeCustomerFacing(Builder $query): void
    {
        $query->whereIn('kind', [MessageKind::Customer->value, MessageKind::AgentReply->value]);
    }
}
