<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * §6.4 settings — runtime-tunable key/value store (FR-6.2). Values override
 * `config/ai.php` defaults without a redeploy; jsonb keeps shapes flexible
 * (categories list, thresholds, model toggles, alarms).
 *
 * @property string $id
 * @property string $key
 * @property array<string, mixed>|scalar $value
 */
final class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'key',
        'value',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }
}
