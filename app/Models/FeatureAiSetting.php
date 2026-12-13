<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiFeature;
use App\Enums\AiProvider;
use Database\Factories\FeatureAiSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The model one AI feature is configured to use, and the bounds on its calls.
 *
 * The pair names a priced ai_models entry rather than a row id, so a rate
 * change (which inserts a new historical row) is picked up automatically and
 * old usage keeps the rate it was charged at.
 *
 * @property int $id
 * @property AiFeature $feature
 * @property AiProvider $provider
 * @property string $model
 * @property int $max_tokens
 * @property float|null $temperature
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'feature',
    'provider',
    'model',
    'max_tokens',
    'temperature',
])]
final class FeatureAiSetting extends Model
{
    /** @use HasFactory<FeatureAiSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'feature' => AiFeature::class,
            'provider' => AiProvider::class,
            'max_tokens' => 'integer',
            'temperature' => 'float',
        ];
    }

    /** The pair key this setting resolves its priced row by. */
    public function pairKey(): string
    {
        return $this->provider->value.':'.$this->model;
    }
}
