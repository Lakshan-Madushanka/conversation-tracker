<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use App\Support\StripeCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Creates a subscription plan, its Stripe product and price, and its ordered
 * feature list.
 *
 * The slug is minted from the name and never changes afterwards: form
 * payloads, the pending_plan mirror and the finance reports name a plan by it.
 * A new plan starts deactivated so it only reaches learners once an admin
 * flips the switch, keeping activation's guards in one place.
 *
 * Stripe runs inside the database transaction so a refusal on either call
 * rolls the whole catalogue row back; a product created before a failed price
 * call is archived best-effort so Stripe is not left with an orphan.
 */
final readonly class CreateSubscriptionPlan
{
    public function __construct(
        private StripeCatalogue $catalogue,
        private RecordAudit $recordAudit,
    ) {}

    /**
     * @param  array{name: string, label: string|null, price_cents: int, credits: int, credit_value: string, description: string|null}  $attributes
     * @param  list<string>  $features
     *
     * @throws ValidationException when Stripe rejects the product or price
     */
    public function handle(User $actor, array $attributes, array $features): SubscriptionPlan
    {
        $productId = null;

        try {
            return DB::transaction(function () use ($actor, $attributes, $features, &$productId): SubscriptionPlan {
                $plan = SubscriptionPlan::query()->create([
                    ...$attributes,
                    'slug' => $this->uniqueSlug($attributes['name']),
                    'is_active' => false,
                    'sort_order' => (int) SubscriptionPlan::query()->max('sort_order') + 1,
                ]);

                try {
                    $productId = $this->catalogue->createProduct($plan);
                    $plan->forceFill(['stripe_product_id' => $productId]);
                    $priceId = $this->catalogue->createPrice($plan, $plan->price_cents);
                } catch (Throwable) {
                    throw ValidationException::withMessages([
                        'stripe' => 'Stripe rejected the plan setup, so nothing was saved. Check the Stripe connection and try again.',
                    ]);
                }

                $plan->forceFill([
                    'stripe_product_id' => $productId,
                    'stripe_price_id' => $priceId,
                ])->save();

                SubscriptionPlanPrice::query()->create([
                    'subscription_plan_id' => $plan->id,
                    'stripe_price_id' => $priceId,
                    'amount_cents' => $plan->price_cents,
                    'currency' => (string) config('billing.currency'),
                    'interval' => 'month',
                ]);

                $this->replaceFeatures($plan, $features);

                $this->recordAudit->handle(
                    actorType: AuditActorType::Admin,
                    action: AuditAction::AdminPlanCreated,
                    actor: $actor,
                    subject: $plan,
                    newValues: $this->snapshot($plan, $features),
                );

                return $plan;
            });
        } catch (Throwable $exception) {
            $this->archiveFailedProduct($productId);

            throw $exception;
        }
    }

    private function archiveFailedProduct(?string $productId): void
    {
        if ($productId === null) {
            return;
        }

        try {
            $this->catalogue->archiveProduct($productId);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  list<string>  $features
     */
    private function replaceFeatures(SubscriptionPlan $plan, array $features): void
    {
        foreach ($features as $index => $body) {
            PlanFeature::query()->create([
                'subscription_plan_id' => $plan->getKey(),
                'body' => $body,
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * @param  list<string>  $features
     * @return array<string, mixed>
     */
    private function snapshot(SubscriptionPlan $plan, array $features): array
    {
        return [
            'slug' => $plan->slug,
            'name' => $plan->name,
            'label' => $plan->label,
            'price_cents' => $plan->price_cents,
            'credits' => $plan->credits,
            'credit_value' => $plan->credit_value,
            'stripe_product_id' => $plan->stripe_product_id,
            'stripe_price_id' => $plan->stripe_price_id,
            'features' => $features,
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'plan';
        $slug = $base;

        for ($suffix = 2; SubscriptionPlan::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
