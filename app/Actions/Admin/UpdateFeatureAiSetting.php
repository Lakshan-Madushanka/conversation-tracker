<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AiFeature;
use App\Enums\AiProvider;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\AiModel;
use App\Models\FeatureAiSetting;
use App\Models\User;
use App\Queries\AiModelCatalog;
use App\Queries\FeatureAiSettings;
use Illuminate\Validation\ValidationException;

/**
 * Points one AI feature at a priced model and bounds its calls.
 *
 * Only a pair with an active pricing row is accepted, so a feature can never
 * be configured to charge from a model nobody has priced. The cached settings
 * are invalidated, so the next paid call uses the new configuration.
 */
final readonly class UpdateFeatureAiSetting
{
    public function __construct(
        private AiModelCatalog $catalog,
        private FeatureAiSettings $settings,
        private RecordAudit $recordAudit,
    ) {}

    public function handle(
        User $actor,
        AiFeature $feature,
        AiProvider $provider,
        string $model,
        int $maxTokens,
        ?float $temperature,
        ?int $topicCount = null,
    ): FeatureAiSetting {
        if (! $this->catalog->activeFor($provider->value, $model) instanceof AiModel) {
            throw ValidationException::withMessages([
                'model' => 'That model has no active price, so it cannot be selected.',
            ]);
        }

        $existing = FeatureAiSetting::query()
            ->where('feature', $feature->value)
            ->first();

        $options = $this->optionsFor($feature, $topicCount);

        $setting = FeatureAiSetting::query()->updateOrCreate(
            ['feature' => $feature->value],
            [
                'provider' => $provider->value,
                'model' => $model,
                'max_tokens' => $maxTokens,
                'temperature' => $temperature,
                'options' => $options,
            ],
        );

        $this->settings->invalidate();

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::AiFeatureSettingUpdated,
            actor: $actor,
            subject: $setting,
            oldValues: $existing === null ? [] : [
                'feature' => $existing->feature->value,
                'provider' => $existing->provider->value,
                'model' => $existing->model,
                'max_tokens' => $existing->max_tokens,
                'temperature' => $existing->temperature,
                'options' => $existing->options,
            ],
            newValues: [
                'feature' => $feature->value,
                'provider' => $provider->value,
                'model' => $model,
                'max_tokens' => $maxTokens,
                'temperature' => $temperature,
                'options' => $options,
            ],
        );

        return $setting;
    }

    /**
     * The feature's own knobs, written whole on every save.
     *
     * A feature without a count never keeps a stale one, and clearing the field
     * returns topic suggestion to its default rather than to nothing.
     *
     * @return array<string, int>
     */
    private function optionsFor(AiFeature $feature, ?int $topicCount): array
    {
        if (! $feature->usesTopicCount()) {
            return [];
        }

        return [
            'topic_count' => $topicCount ?? FeatureAiSetting::DEFAULT_TOPIC_COUNT,
        ];
    }
}
