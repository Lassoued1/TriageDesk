<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\UserRole;
use Illuminate\Support\Facades\App;
use RuntimeException;

final class DemoCredentials
{
    public static function validate(): void
    {
        if (App::environment('production')) {
            $password = config('triagedesk.demo_staff_password');

            if (! is_string($password) || strlen($password) < 16) {
                throw new RuntimeException('Set TRIAGEDESK_DEMO_STAFF_PASSWORD to at least 16 characters before production demo seeding or reset.');
            }
        }
    }

    public static function password(UserRole $role): string
    {
        if ($role === UserRole::Guest || ! App::environment('production')) {
            return 'password';
        }

        self::validate();

        return (string) config('triagedesk.demo_staff_password');
    }
}
