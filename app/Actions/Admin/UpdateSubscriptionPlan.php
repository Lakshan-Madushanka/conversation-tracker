<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Jobs\MovePlanSubscribersToCurrentPrice;
use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use App\Queries\PlanCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Applies an admin's edits to a plan and its ordered feature list.
 *
 * The slug is the stable handle and never moves. While any subscriber is
 * inside the seven-day window before their next renewal the whole edit is
 * refused: the notice rules treat name and price changes as one event, and a
 * half-editable plan would only confuse the admin about what was disclosed.
 *
 * Stripe product and price work runs before the local write so a Stripe refusal
 * leaves the catalogue untouched. A pointer change writes the ledger rows in
 * the same transaction and dispatches the subscriber move after commit.
 */
final readonly class UpdateSubscriptionPlan
{
    public function __construct(
        private PlanCatalogue $catalogue,
        private SyncPlanStripeProduct $syncProduct,
        private ResolvePlanStripePrice $resolvePrice,
        private RecordAudit $recordAudit,
    ) {}

    /**
     * @param  array{name: string, label: string|null, price_cents: int, credits: int, credit_value: string, description: string|null}  $attributes
     * @param  list<string>  $features
     *
     * @throws ValidationException when the seven-day window is open or Stripe rejects the change
     */
    public function handle(User $actor, SubscriptionPlan $plan, array $attributes, array $features): void
    {
        if (! $this->catalogue->isEditable($plan)) {
            throw ValidationException::withMessages([
                'name' => 'Subscribers renew within '.PlanCatalogue::EDIT_WINDOW_DAYS
                    .' days. Edits open once that window passes.',
            ]);
        }

        $old = [
            'name' => $plan->name,
            'label' => $plan->label,
            'price_cents' => $plan->price_cents,
            'credits' => $plan->credits,
            'credit_value' => $plan->credit_value,
            'description' => $plan->description,
            'stripe_product_id' => $plan->stripe_product_id,
            'stripe_price_id' => $plan->stripe_price_id,
            'features' => $plan->features()->pluck('body')->all(),
        ];

        $oldPriceId = $plan->stripePriceId();
        $oldProductId = $plan->stripe_product_id;
        $detailsChanged = $attributes['name'] !== $plan->name
            || $attributes['description'] !== $plan->description;
        $priceChanged = $attributes['price_cents'] !== $plan->price_cents;
        $needsStripeSync = $detailsChanged || $priceChanged || $oldPriceId === null;

        $plan->fill($attributes);

        $productId = $oldProductId;
        $newPriceId = $oldPriceId;

        if ($needsStripeSync) {
            try {
                $productId = $this->syncProduct->handle($plan, $detailsChanged);
                $plan->forceFill(['stripe_product_id' => $productId]);

                if ($priceChanged || $oldProductId === null || $oldPriceId === null) {
                    $newPriceId = $this->resolvePrice->handle($plan, $plan->price_cents);
                }
            } catch (Throwable) {
                throw ValidationException::withMessages([
                    'stripe' => 'Stripe rejected the plan change, so nothing was saved. Check the Stripe connection and try again.',
                ]);
            }
        }

        $plan->forceFill([
            'stripe_product_id' => $productId,
            'stripe_price_id' => $newPriceId,
        ]);

        DB::transaction(function () use ($actor, $plan, $attributes, $features, $old, $oldPriceId, $newPriceId): void {
            if ($oldPriceId !== null && $newPriceId !== $oldPriceId) {
                SubscriptionPlanPrice::query()->firstOrCreate(
                    ['stripe_price_id' => $oldPriceId],
                    [
                        'subscription_plan_id' => $plan->id,
                        'amount_cents' => $old['price_cents'],
                        'currency' => (string) config('billing.currency'),
                        'interval' => 'month',
                        'archived_at' => null,
                    ],
                );
            }

            $plan->save();

            if ($newPriceId !== null) {
                SubscriptionPlanPrice::query()->updateOrCreate(
                    ['stripe_price_id' => $newPriceId],
                    [
                        'subscription_plan_id' => $plan->id,
                        'amount_cents' => $plan->price_cents,
                        'currency' => (string) config('billing.currency'),
                        'interval' => 'month',
                        'archived_at' => null,
                    ],
                );
            }

            $plan->features()->delete();

            foreach ($features as $index => $body) {
                PlanFeature::query()->create([
                    'subscription_plan_id' => $plan->getKey(),
                    'body' => $body,
                    'sort_order' => $index,
                ]);
            }

            $this->recordAudit->handle(
                actorType: AuditActorType::Admin,
                action: AuditAction::AdminPlanUpdated,
                actor: $actor,
                subject: $plan,
                oldValues: $old,
                newValues: [
                    ...$attributes,
                    'stripe_product_id' => $plan->stripe_product_id,
                    'stripe_price_id' => $plan->stripe_price_id,
                    'features' => $features,
                ],
            );
        });

        if ($newPriceId !== $oldPriceId) {
            MovePlanSubscribersToCurrentPrice::dispatch($plan->id);
        }
    }
}
