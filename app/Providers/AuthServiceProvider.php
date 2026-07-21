<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Capability;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Registers one Gate per §6.7 capability, delegating to the role matrix on
 * UserRole. Routes authorize with `can:<capability value>`; the matrix itself
 * is verified by TC-SEC-01.
 */
final class AuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (Capability::cases() as $capability) {
            Gate::define(
                $capability->value,
                fn (User $user): bool => $user->role->allows($capability),
            );
        }
    }
}
