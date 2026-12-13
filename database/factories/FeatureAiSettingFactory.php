<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiFeature;
use App\Enums\AiProvider;
use App\Models\AiModel;
use App\Models\FeatureAiSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeatureAiSetting>
 */
class FeatureAiSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'feature' => AiFeature::RolePlayQuestion,
            'provider' => AiProvider::Openai,
            // The pair the AiModel factory prices by default.
            'model' => 'gpt-5-mini',
            'max_tokens' => 1024,
            'temperature' => null,
        ];
    }

    public function feature(AiFeature $feature): static
    {
        return $this->state(fn (): array => ['feature' => $feature]);
    }

    /** Point the setting at another priced pair, for example the Gemini row. */
    public function forModel(AiModel $model): static
    {
        return $this->state(fn (): array => [
            'provider' => AiProvider::from($model->provider),
            'model' => $model->model,
        ]);
    }
}
