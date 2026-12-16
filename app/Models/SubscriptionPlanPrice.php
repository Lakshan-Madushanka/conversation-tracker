<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\SubscriptionPlanPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One Stripe price a plan has been sold at.
 *
 * Rows stay linked to the plan after the current pointer moves on, so
 * subscribers, invoices and reports on an old price keep resolving to the plan.
 * A non-current row stays unarchived while renewing subscribers remain on it.
 *
 * @property int $id
 * @property int $subscription_plan_id
 * @property string $stripe_price_id
 * @property int $amount_cents
 * @property string $currency
 * @property string $interval
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'subscription_plan_id',
    'stripe_price_id',
    'amount_cents',
    'currency',
    'interval',
    'archived_at',
])]
final class SubscriptionPlanPrice extends Model
{
    /** @use HasFactory<SubscriptionPlanPriceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }
}
