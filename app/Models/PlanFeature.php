<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlanFeatureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of a plan's feature list, or a common benefit when no plan is set.
 *
 * The learner sees these in exactly the saved order, so the admin screen's
 * reorder controls are the only thing that moves a row's sort_order.
 *
 * @property int $id
 * @property int|null $subscription_plan_id
 * @property string $body
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['subscription_plan_id', 'body', 'sort_order'])]
final class PlanFeature extends Model
{
    /** @use HasFactory<PlanFeatureFactory> */
    use HasFactory;

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    /**
     * The shared benefits, in saved order.
     *
     * @param  Builder<PlanFeature>  $query
     */
    #[Scope]
    protected function common(Builder $query): void
    {
        $query->whereNull('subscription_plan_id')->orderBy('sort_order');
    }
}
