<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketPriority;
use Database\Factories\SlaPolicyFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * §6.4 sla_policies — one row per priority: the first-response target in
 * minutes (FR-3.3), admin-configurable (FR-6.2).
 *
 * @property string $id
 * @property TicketPriority $priority
 * @property int $first_response_minutes
 */
final class SlaPolicy extends Model
{
    /** @use HasFactory<SlaPolicyFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'priority',
        'first_response_minutes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'priority' => TicketPriority::class,
            'first_response_minutes' => 'integer',
        ];
    }
}
