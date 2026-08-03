<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiCallPurpose;
use App\Enums\AiCallStatus;
use Database\Factories\AiCallFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * §6.4 ai_calls — the audit + cost record for one Claude call (FR-2.4). Written
 * by App\Ai\LoggingClaudeGateway for every call, success or failure.
 *
 * @property string $id
 * @property AiCallPurpose $purpose
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $cache_read_tokens
 * @property int $cache_write_tokens
 * @property string $cost_eur
 * @property int $latency_ms
 * @property AiCallStatus $status
 * @property string|null $error_code
 */
final class AiCall extends Model
{
    /** @use HasFactory<AiCallFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'purpose',
        'model',
        'input_tokens',
        'output_tokens',
        'cache_read_tokens',
        'cache_write_tokens',
        'cost_eur',
        'latency_ms',
        'status',
        'error_code',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'purpose' => AiCallPurpose::class,
            'status' => AiCallStatus::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cache_read_tokens' => 'integer',
            'cache_write_tokens' => 'integer',
            'latency_ms' => 'integer',
            'cost_eur' => 'decimal:5',
        ];
    }
}
