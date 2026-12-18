<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\AiFeature;
use App\Models\FeatureAiSetting;
use Illuminate\Support\Facades\Cache;

/**
 * The per-feature AI configuration the gateway charges from.
 *
 * Settings change rarely and are read on every paid call, so the whole set is
 * cached and every admin write invalidates it: a changed model or token bound
 * takes effect from the next call, never from a stale cache.
 */
final readonly class FeatureAiSettings
{
    private const string CACHE_KEY = 'feature-ai-settings';

    /**
     * Every configured feature, keyed by the feature's stored value.
     *
     * @return array<string, FeatureAiSetting>
     */
    public function all(): array
    {
        $settings = $this->cachedSettings();

        if ($settings !== null) {
            return $settings;
        }

        $settings = FeatureAiSetting::query()
            ->get()
            ->keyBy(fn (FeatureAiSetting $setting): string => $setting->feature->value)
            ->all();

        Cache::forever(self::CACHE_KEY, $settings);

        return $settings;
    }

    /** The setting one feature calls with, or null when it is not configured. */
    public function for(AiFeature $feature): ?FeatureAiSetting
    {
        return $this->all()[$feature->value] ?? null;
    }

    /** Drop the cached set after any write, so the next read is fresh. */
    public function invalidate(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, FeatureAiSetting>|null
     */
    private function cachedSettings(): ?array
    {
        $settings = Cache::get(self::CACHE_KEY);

        if (! is_array($settings)) {
            return null;
        }

        foreach ($settings as $feature => $setting) {
            if (! is_string($feature) || ! $setting instanceof FeatureAiSetting) {
                return null;
            }
        }

        /** @var array<string, FeatureAiSetting> $settings */
        return $settings;
    }
}
