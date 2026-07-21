<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * §6.4 — internal notes are never sent to the customer (FR-3.2).
 */
enum MessageKind: string
{
    use HasValues;

    case Customer = 'customer';
    case AgentReply = 'agent_reply';
    case InternalNote = 'internal_note';
}
