<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Ops\Preflight;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->app['env'] = 'production';
    Config::set('triagedesk.demo_mode', true);
    Config::set('triagedesk.demo_staff_password', 'private-staff-demo-passphrase');
});

it('keeps production demo staff credentials private and the guest public (FR-6.4, NFR-3)', function () {
    Artisan::call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

    foreach (User::where('role', '!=', UserRole::Guest->value)->get() as $staff) {
        expect(Hash::check('password', $staff->password))->toBeFalse()
            ->and(Hash::check('private-staff-demo-passphrase', $staff->password))->toBeTrue();
    }

    expect(Hash::check('password', User::where('role', UserRole::Guest)->sole()->password))->toBeTrue();
});

it('refuses a production reset before deleting data when the staff secret is missing (NFR-3)', function () {
    $user = User::factory()->create();
    Config::set('triagedesk.demo_staff_password', null);

    expect(fn () => Artisan::call('demo:reset'))->toThrow(RuntimeException::class)
        ->and(User::find($user->id))->not->toBeNull();
});

it('blocks go-live when an existing staff account has the published demo password (NFR-3)', function () {
    User::factory()->create(['role' => UserRole::Admin, 'password' => Hash::make('password')]);
    User::factory()->create(['role' => UserRole::Guest]);
    $check = collect(app(Preflight::class)->run())->keyBy('name')->get('Demo mode');

    expect($check->failed())->toBeTrue()
        ->and($check->detail)->toContain('published demo password');
});
