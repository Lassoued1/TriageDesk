<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\Capability;
use App\Models\Category;
use App\Support\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * S8 settings (FR-6.2): the knobs an admin can turn without a redeploy —
 * categories, the manual-triage confidence threshold, the classification model
 * toggle, and the daily cost alarm. Values are written to the `settings` table
 * and override config defaults on the next read (TC-ADM-01).
 *
 * Every action requires ManageSettings (§6.7), so agents and guests cannot
 * reach this screen at all — the route is gated too.
 */
#[Layout('components.layouts.app')]
final class SettingsPage extends Component
{
    use AuthorizesRequests;

    #[Validate('required|numeric|min:0|max:1')]
    public string $confidenceThreshold = '';

    #[Validate('required|string')]
    public string $triageModel = '';

    #[Validate('required|numeric|min:0')]
    public string $dailyCostAlarmEur = '';

    #[Validate('required|string|max:60')]
    public string $newCategory = '';

    public function mount(Settings $settings): void
    {
        $this->authorize(Capability::ManageSettings->value);

        $this->confidenceThreshold = (string) $settings->confidenceThreshold();
        $this->triageModel = $settings->triageModel();
        $this->dailyCostAlarmEur = (string) $settings->dailyCostAlarmEur();
    }

    /**
     * Save the AI knobs. Takes effect on the next triage run — no redeploy.
     */
    public function saveAi(Settings $settings): void
    {
        $this->authorize(Capability::ManageSettings->value);
        $this->validateOnly('confidenceThreshold');
        $this->validateOnly('dailyCostAlarmEur');

        if (! in_array($this->triageModel, $settings->availableModels(), true)) {
            $this->addError('triageModel', __('settings.errors.unknown_model'));

            return;
        }

        $settings->set(Settings::CONFIDENCE_THRESHOLD, (float) $this->confidenceThreshold);
        $settings->set(Settings::TRIAGE_MODEL, $this->triageModel);
        $settings->set(Settings::DAILY_COST_ALARM_EUR, (float) $this->dailyCostAlarmEur);

        session()->flash('settings-saved', __('settings.saved'));
    }

    public function addCategory(): void
    {
        $this->authorize(Capability::ManageSettings->value);
        $this->validateOnly('newCategory');

        $slug = Str::slug($this->newCategory);

        if ($slug === '' || Category::where('slug', $slug)->exists()) {
            $this->addError('newCategory', __('settings.errors.duplicate_category'));

            return;
        }

        Category::create(['name' => $this->newCategory, 'slug' => $slug, 'active' => true]);

        $this->newCategory = '';
    }

    /**
     * Retiring a category keeps its history intact — triage simply stops
     * offering it (only active categories reach the schema enum, §4.3).
     */
    public function toggleCategory(string $categoryId): void
    {
        $this->authorize(Capability::ManageSettings->value);

        $category = Category::find($categoryId);

        $category?->update(['active' => ! $category->active]);
    }

    public function render(Settings $settings): View
    {
        return view('livewire.admin.settings-page', [
            'categories' => Category::query()->orderBy('name')->get(),
            'models' => $settings->availableModels(),
        ]);
    }
}
