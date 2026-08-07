<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;

/**
 * Runtime-tunable configuration (FR-6.2, §7.1): values stored in the `settings`
 * table override the `config/ai.php` defaults, so an admin can retune the system
 * from S8 without a redeploy (TC-ADM-01).
 *
 * Reads hit the table on every call rather than a cache. That is deliberate: a
 * cached value would go stale inside long-running Horizon workers, which is
 * exactly where a changed threshold or model has to take effect. One indexed
 * lookup is negligible next to the Claude call it precedes.
 */
final class Settings
{
    public const CONFIDENCE_THRESHOLD = 'confidence_threshold';

    public const TRIAGE_MODEL = 'triage_model';

    public const DRAFT_MODEL = 'draft_model';

    public const DAILY_COST_ALARM_EUR = 'daily_cost_alarm_eur';

    /**
     * The minimum field confidence required to apply triage labels (FR-2.3).
     */
    public function confidenceThreshold(): float
    {
        return $this->float(self::CONFIDENCE_THRESHOLD, (float) config('ai.confidence_threshold'));
    }

    /**
     * The classification model, admin-switchable between Opus and Haiku (§4.2).
     */
    public function triageModel(): string
    {
        $model = $this->string(self::TRIAGE_MODEL, (string) config('ai.models.triage'));

        // An unpriced model would break cost accounting (§4.6); fall back to the
        // configured default rather than trusting a stale stored value.
        return in_array($model, $this->availableModels(), true)
            ? $model
            : (string) config('ai.models.triage');
    }

    /**
     * The reply-drafting model (§4.2). Kept separate from the triage model on
     * purpose: triage can be routed to a cheaper model without touching the
     * quality of what a customer eventually reads.
     */
    public function draftModel(): string
    {
        $model = $this->string(self::DRAFT_MODEL, (string) config('ai.models.draft'));

        return in_array($model, $this->availableModels(), true)
            ? $model
            : (string) config('ai.models.draft');
    }

    /**
     * Daily AI-spend alarm threshold in euros (§4.6 / FR-6.2).
     */
    public function dailyCostAlarmEur(): float
    {
        return $this->float(self::DAILY_COST_ALARM_EUR, (float) config('ai.daily_cost_alarm_eur'));
    }

    /**
     * Models the app can both call and cost — i.e. those priced in config/ai.php.
     *
     * @return list<string>
     */
    public function availableModels(): array
    {
        $prices = config('ai.prices');

        return is_array($prices) ? array_map(strval(...), array_keys($prices)) : [];
    }

    /**
     * Persist one setting, creating it on first write.
     */
    public function set(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * The raw stored value, or null when the setting has never been written.
     */
    public function get(string $key): mixed
    {
        return Setting::query()->where('key', $key)->value('value');
    }

    private function float(string $key, float $default): float
    {
        $value = $this->get($key);

        return is_numeric($value) ? (float) $value : $default;
    }

    private function string(string $key, string $default): string
    {
        $value = $this->get($key);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
