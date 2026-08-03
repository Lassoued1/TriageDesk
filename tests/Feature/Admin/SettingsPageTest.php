<?php

declare(strict_types=1);

use App\Ai\Prompts\TriagePrompt;
use App\Enums\UserRole;
use App\Livewire\Admin\SettingsPage;
use App\Models\Category;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| S8 settings — runtime tuning without a redeploy (FR-6.2)
|--------------------------------------------------------------------------
|
| TC-ADM-01: a saved threshold or model toggle must be visible to the code that
| consumes it on the next read, with no restart and no config change.
|
*/

uses(RefreshDatabase::class);

function admin(): User
{
    return User::factory()->create(['role' => UserRole::Admin]);
}

it('applies a saved confidence threshold immediately (TC-ADM-01, FR-6.2)', function () {
    config()->set('ai.confidence_threshold', 0.70);

    Livewire::actingAs(admin())
        ->test(SettingsPage::class)
        ->set('confidenceThreshold', '0.95')
        ->call('saveAi')
        ->assertHasNoErrors();

    // Read through a fresh service instance: this is what TriageTicket does.
    expect(app(Settings::class)->confidenceThreshold())->toBe(0.95);
});

it('applies a saved model toggle to the very next prompt (TC-ADM-01, FR-6.2)', function () {
    config()->set('ai.models.triage', 'claude-opus-4-8');

    Livewire::actingAs(admin())
        ->test(SettingsPage::class)
        ->set('triageModel', 'claude-haiku-4-5')
        ->call('saveAi')
        ->assertHasNoErrors();

    $request = app(TriagePrompt::class)->build('subject', 'body', ['billing']);

    expect($request->model)->toBe('claude-haiku-4-5');
});

it('saves the daily cost alarm (FR-6.2)', function () {
    Livewire::actingAs(admin())
        ->test(SettingsPage::class)
        ->set('dailyCostAlarmEur', '2.50')
        ->call('saveAi')
        ->assertHasNoErrors();

    expect(app(Settings::class)->dailyCostAlarmEur())->toBe(2.5);
});

it('falls back to config when nothing is stored (FR-6.2)', function () {
    config()->set('ai.confidence_threshold', 0.55);
    config()->set('ai.models.triage', 'claude-opus-4-8');

    expect(app(Settings::class)->confidenceThreshold())->toBe(0.55)
        ->and(app(Settings::class)->triageModel())->toBe('claude-opus-4-8');
});

it('ignores a stored model that has no pricing (§4.6)', function () {
    config()->set('ai.models.triage', 'claude-opus-4-8');
    app(Settings::class)->set(Settings::TRIAGE_MODEL, 'claude-does-not-exist');

    // An unpriced model would break cost accounting, so the default wins.
    expect(app(Settings::class)->triageModel())->toBe('claude-opus-4-8');
});

it('rejects a threshold outside 0..1 (FR-6.2)', function () {
    Livewire::actingAs(admin())
        ->test(SettingsPage::class)
        ->set('confidenceThreshold', '1.4')
        ->call('saveAi')
        ->assertHasErrors('confidenceThreshold');
});

it('adds a category and offers it to the classifier (FR-6.2, §4.3)', function () {
    Livewire::actingAs(admin())
        ->test(SettingsPage::class)
        ->set('newCategory', 'Billing issues')
        ->call('addCategory')
        ->assertHasNoErrors();

    $category = Category::sole();
    expect($category->name)->toBe('Billing issues')
        ->and($category->slug)->toBe('billing-issues')
        ->and($category->active)->toBeTrue();
});

it('refuses a duplicate category (FR-6.2)', function () {
    Category::factory()->create(['name' => 'Billing', 'slug' => 'billing']);

    Livewire::actingAs(admin())
        ->test(SettingsPage::class)
        ->set('newCategory', 'Billing')
        ->call('addCategory')
        ->assertHasErrors('newCategory');

    expect(Category::count())->toBe(1);
});

it('retires and restores a category without touching tickets (FR-6.2)', function () {
    $category = Category::factory()->create(['active' => true]);

    $component = Livewire::actingAs(admin())->test(SettingsPage::class);

    $component->call('toggleCategory', $category->id);
    expect($category->refresh()->active)->toBeFalse();

    $component->call('toggleCategory', $category->id);
    expect($category->refresh()->active)->toBeTrue();
});

it('keeps agents and guests out of settings (TC-SEC-01, FR-6.1)', function (UserRole $role) {
    Livewire::actingAs(User::factory()->create(['role' => $role]))
        ->test(SettingsPage::class)
        ->assertForbidden();
})->with([
    'agent' => [UserRole::Agent],
    'guest' => [UserRole::Guest],
]);

it('gates the settings route itself (TC-SEC-01, FR-6.1)', function () {
    $this->actingAs(User::factory()->create(['role' => UserRole::Agent]))
        ->get(route('settings'))
        ->assertForbidden();

    $this->actingAs(admin())
        ->get(route('settings'))
        ->assertOk();
});
