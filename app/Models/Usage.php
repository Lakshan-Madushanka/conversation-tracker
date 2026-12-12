<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiFeature;
use App\Models\Concerns\BelongsToLearner;
use Carbon\Carbon;
use Database\Factories\UsageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Cashier\Subscription;

/**
 * One metered AI call: who made it, which model answered, the true dollar
 * cost, the credits drawn, and the billing period it belonged to.
 *
 * The row is written only after the provider answered. A failed call records
 * nothing, so a learner is never charged for an answer that never arrived.
 * Overshoot is truthful: credits_used is the full cost even when it pushed a
 * grant below zero.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $subscription_id
 * @property int|null $ai_model_id
 * @property string $provider
 * @property string $model
 * @property AiFeature $feature
 * @property int $input_tokens
 * @property int $output_tokens
 * @property string $ai_charge
 * @property string $platform_charge
 * @property string $total_charge
 * @property string $credits_used
 * @property Carbon|null $period_start
 * @property Carbon|null $period_end
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'subscription_id',
    'ai_model_id',
    'provider',
    'model',
    'feature',
    'input_tokens',
    'output_tokens',
    'ai_charge',
    'platform_charge',
    'total_charge',
    'credits_used',
    'period_start',
    'period_end',
])]
#[Table(name: 'usage')]
final class Usage extends Model
{
    /** @use HasFactory<UsageFactory> */
    use BelongsToLearner, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'feature' => AiFeature::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'ai_charge' => 'decimal:8',
            'platform_charge' => 'decimal:8',
            'total_charge' => 'decimal:8',
            'credits_used' => 'decimal:8',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return BelongsTo<AiModel, $this>
     */
    public function aiModel(): BelongsTo
    {
        return $this->belongsTo(AiModel::class);
    }
}
