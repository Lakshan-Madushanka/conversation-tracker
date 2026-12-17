<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AiFeature;
use App\Enums\AiProvider;
use App\Models\FeatureAiSetting;
use App\Models\User;
use App\Queries\FeatureAiSettings;
use Illuminate\Support\Facades\DB;

final readonly class ApplyAiFeatureDefaults
{
    public function __construct(
        private UpdateFeatureAiSetting $updateFeatureAiSetting,
        private FeatureAiSettings $settings,
    ) {}

    public function handle(
        User $actor,
        AiProvider $provider,
        string $model,
        int $maxTokens,
    ): void {
        $existingSettings = $this->settings->all();

        DB::transaction(function () use ($actor, $provider, $model, $maxTokens, $existingSettings): void {
            foreach (AiFeature::cases() as $feature) {
                $existing = $existingSettings[$feature->value] ?? null;

                $this->updateFeatureAiSetting->handle(
                    actor: $actor,
                    feature: $feature,
                    provider: $provider,
                    model: $model,
                    maxTokens: $maxTokens,
                    temperature: $existing instanceof FeatureAiSetting ? $existing->temperature : null,
                    topicCount: $feature->usesTopicCount() && $existing instanceof FeatureAiSetting
                        ? $existing->topicCount()
                        : null,
                );
            }
        });
    }
}
