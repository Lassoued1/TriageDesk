<?php

declare(strict_types=1);

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/*
|--------------------------------------------------------------------------
| TC-SEC-01 — permissions matrix (SPECIFICATION.md §6.7)
|--------------------------------------------------------------------------
|
| Asserted per (role × capability) against the registered Gates. Runs without
| the database: an unsaved User still carries the role cast, and the Gate
| closures only read $user->role — so this stays green even before Postgres
| is up, and it is the authoritative check on the authorization layer.
|
*/

/**
 * Expected allow/deny straight from §6.7 — hardcoded so the test is an
 * independent spec check, not a mirror of UserRole::allows().
 *
 * @return array<string, array<string, bool>>
 */
function expectedMatrix(): array
{
    return [
        UserRole::Admin->value => array_fill_keys(Capability::values(), true),
        UserRole::Agent->value => [
            Capability::ViewTickets->value => true,
            Capability::ChangeStatusOrAssign->value => true,
            Capability::GenerateDraft->value => true,
            Capability::SendReply->value => true,
            Capability::ManageArticles->value => true,
            Capability::ManageSettings->value => false,
            Capability::RerunTriage->value => true,
        ],
        UserRole::Guest->value => [
            Capability::ViewTickets->value => true,
            Capability::ChangeStatusOrAssign->value => false,
            Capability::GenerateDraft->value => false,
            Capability::SendReply->value => false,
            Capability::ManageArticles->value => false,
            Capability::ManageSettings->value => false,
            Capability::RerunTriage->value => false,
        ],
    ];
}

dataset('role_capability', function () {
    foreach (UserRole::cases() as $role) {
        foreach (Capability::cases() as $capability) {
            yield "{$role->value} x {$capability->value}" => [$role, $capability];
        }
    }
});

it('enforces the permissions matrix per capability (FR-6.1)', function (UserRole $role, Capability $capability) {
    $user = new User(['role' => $role]);
    $expected = expectedMatrix()[$role->value][$capability->value];

    expect(Gate::forUser($user)->allows($capability->value))->toBe($expected)
        ->and($user->permits($capability))->toBe($expected);
})->with('role_capability');

it('never lets a guest mutate anything (FR-6.1)', function () {
    $guest = new User(['role' => UserRole::Guest]);

    foreach (Capability::cases() as $capability) {
        if ($capability === Capability::ViewTickets) {
            continue;
        }

        expect(Gate::forUser($guest)->allows($capability->value))->toBeFalse();
    }
});

it('keeps the expected matrix in sync with the Capability enum (FR-6.1)', function () {
    $matrix = expectedMatrix();

    foreach (UserRole::cases() as $role) {
        expect(array_keys($matrix[$role->value]))->toEqualCanonicalizing(Capability::values());
    }
});
