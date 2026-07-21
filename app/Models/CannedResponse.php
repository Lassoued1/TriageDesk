<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Locale;
use Database\Factories\CannedResponseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * §6.4 canned_responses — locale-aware snippets insertable into the reply
 * editor (FR-3.4).
 *
 * @property string $id
 * @property string $title
 * @property string $body
 * @property Locale $locale
 */
final class CannedResponse extends Model
{
    /** @use HasFactory<CannedResponseFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'title',
        'body',
        'locale',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'locale' => Locale::class,
        ];
    }
}
