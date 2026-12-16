<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A Premium plan a learner can subscribe to, managed by an admin.
 *
 * The slug is the stable handle: form payloads, the users.pending_plan mirror
 * and the finance reports all name a plan by it, so renaming the card never
 * moves history. Prices are integer cents and credit values exact decimal
 * strings, matching the ledger.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $label
 * @property int $price_cents
 * @property int $credits
 * @property string $credit_value
 * @property string|null $description
 * @property string|null $stripe_price_id
 * @property string|null $stripe_product_id
 * @property Carbon|null $stripe_sync_failed_at
 * @property string|null $stripe_sync_error
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'slug',
    'name',
    'label',
    'price_cents',
    'credits',
    'credit_value',
    'description',
    'stripe_price_id',
    'stripe_product_id',
    'stripe_sync_failed_at',
    'stripe_sync_error',
    'is_active',
    'sort_order',
])]
final class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'credits' => 'integer',
            'is_active' => 'boolean',
            'stripe_sync_failed_at' => 'datetime',
        ];
    }

    /** @return HasMany<PlanFeature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(PlanFeature::class)->orderBy('sort_order');
    }

    /** @return HasMany<SubscriptionPlanPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(SubscriptionPlanPrice::class)->orderBy('id');
    }

    /**
     * The plans a learner may buy. Premium is offered only while at least one
     * row is active.
     *
     * @param  Builder<SubscriptionPlan>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Catalogue order: the admin's sort choice, oldest row first on a tie.
     *
     * @param  Builder<SubscriptionPlan>  $query
     */
    #[Scope]
    protected function inCatalogueOrder(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /** The plan a Stripe price belongs to, current or superseded, or null for an unknown price. */
    public static function forStripePriceId(?string $priceId): ?self
    {
        if ($priceId === null || $priceId === '') {
            return null;
        }

        $plan = self::query()->where('stripe_price_id', $priceId)->first();

        if ($plan instanceof self) {
            return $plan;
        }

        return self::query()
            ->whereHas('prices', fn (Builder $query): Builder => $query->where('stripe_price_id', $priceId))
            ->first();
    }

    /** The plan a stored slug names, or null if it is no longer in the table. */
    public static function forSlug(?string $slug): ?self
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        return self::query()->where('slug', $slug)->first();
    }

    /** The monthly price as it is shown to the learner, e.g. "$12.00". */
    public function formattedPrice(): string
    {
        return '$'.intdiv($this->price_cents, 100).'.'.str_pad(
            (string) ($this->price_cents % 100),
            2,
            '0',
            STR_PAD_LEFT,
        );
    }

    /** The Stripe price this plan maps to, or null until it is configured. */
    public function stripePriceId(): ?string
    {
        return $this->stripe_price_id !== null && $this->stripe_price_id !== ''
            ? $this->stripe_price_id
            : null;
    }

    /**
     * Every Stripe price linked to this plan: the current pointer first, then
     * every ledger row, current or superseded.
     *
     * @return list<string>
     */
    public function stripePriceIds(): array
    {
        $priceIds = $this->prices->pluck('stripe_price_id')->all();
        $current = $this->stripePriceId();

        if ($current !== null) {
            array_unshift($priceIds, $current);
        }

        $unique = [];

        foreach ($priceIds as $priceId) {
            if (is_string($priceId) && $priceId !== '' && ! in_array($priceId, $unique, true)) {
                $unique[] = $priceId;
            }
        }

        return $unique;
    }

    /**
     * Superseded prices that still have no archived mark, i.e. work the move
     * job has not finished yet.
     *
     * @return list<string>
     */
    public function pendingPriceIds(): array
    {
        $current = $this->stripePriceId();
        $pending = [];

        foreach ($this->prices as $price) {
            if ($price->archived_at === null && $price->stripe_price_id !== $current) {
                $pending[] = $price->stripe_price_id;
            }
        }

        return $pending;
    }

    /** Whether checkout can be offered for this plan. */
    public function isConfigured(): bool
    {
        return $this->stripePriceId() !== null;
    }

    /** Whether moving from $current to this plan costs more each month. */
    public function isUpgradeFrom(self $current): bool
    {
        return $this->price_cents > $current->price_cents;
    }
}
