<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * §6.4 attachments — stored file metadata; the binary lives on the
 * local/S3-compatible disk at `path` (FR-1.6).
 *
 * @property string $id
 * @property string $message_id
 * @property string $filename
 * @property string $mime
 * @property int $size_bytes
 * @property string $path
 */
final class Attachment extends Model
{
    /** @use HasFactory<AttachmentFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'message_id',
        'filename',
        'mime',
        'size_bytes',
        'path',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
