<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * FR-6.1 — Admin, Agent, and the read-only demo Guest.
 */
enum UserRole: string
{
    use HasValues;

    case Admin = 'admin';
    case Agent = 'agent';
    case Guest = 'guest';

    /**
     * The §6.7 permissions matrix — the single source of truth enforced by
     * TC-SEC-01. Admins do everything; agents do everything except managing
     * configuration; the demo guest is strictly read-only.
     */
    public function allows(Capability $capability): bool
    {
        return match ($this) {
            self::Admin => true,
            self::Agent => $capability !== Capability::ManageSettings,
            self::Guest => $capability === Capability::ViewTickets,
        };
    }

    public function isAdmin(): bool
    {
        return $this === self::Admin;
    }

    public function isAgent(): bool
    {
        return $this === self::Agent;
    }

    public function isGuest(): bool
    {
        return $this === self::Guest;
    }

    /**
     * The role as shown to a person, in their language (FR-6.3).
     *
     * Two of the three read the same in English and French, which is precisely
     * why this was hardcoded English for three sprints without looking wrong.
     */
    public function label(): string
    {
        return __('auth.role.'.$this->value);
    }
}
