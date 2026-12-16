<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Queries\PlanCatalogue;
use App\Support\StripeCatalogue;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Removes a plan from the catalogue for good.
 *
 * Deletion is refused while subscriptions still ride the plan, including
 * subscribers still on a superseded price, and the features go with the row
 * through the migration's cascade — history is refused, not cascaded. Before
 * the local row disappears the plan's unarchived prices, its current price and
 * its Stripe product are archived; a Stripe refusal aborts the deletion so a
 * live product is never orphaned. A learner's pending_plan mirror may outlive
 * the plan; the renewal job treats an unknown slug as nothing to apply.
 */
final readonly class DeleteSubscriptionPlan
{
    public function __construct(
        private PlanCatalogue $catalogue,
        private StripeCatalogue $stripeCatalogue,
        private RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException when the plan still has subscribers or Stripe refuses the archive
     */
    public function handle(User $actor, SubscriptionPlan $plan): void
    {
        $subscribers = $this->catalogue->activeSubscriptionCount($plan);

        if ($subscribers > 0) {
            throw ValidationException::withMessages([
                'plan' => 'This plan still has '.$subscribers
                    .' active subscription'.($subscribers === 1 ? '' : 's').
                    '. It can be deleted once they end.',
            ]);
        }

        $snapshot = [
            'slug' => $plan->slug,
            'name' => $plan->name,
            'label' => $plan->label,
            'price_cents' => $plan->price_cents,
            'credits' => $plan->credits,
            'credit_value' => $plan->credit_value,
            'stripe_price_id' => $plan->stripe_price_id,
            'features' => $plan->features()->pluck('body')->all(),
        ];

        $this->archiveInStripe($plan);

        $plan->delete();

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::AdminPlanDeleted,
            actor: $actor,
            oldValues: $snapshot,
        );
    }

    /**
     * @throws ValidationException when Stripe rejects archiving a price or the product
     */
    private function archiveInStripe(SubscriptionPlan $plan): void
    {
        $priceIds = [];

        $current = $plan->stripePriceId();

        if ($current !== null) {
            $priceIds[] = $current;
        }

        foreach ($plan->prices()->whereNull('archived_at')->pluck('stripe_price_id') as $priceId) {
            if (is_string($priceId) && $priceId !== '' && ! in_array($priceId, $priceIds, true)) {
                $priceIds[] = $priceId;
            }
        }

        $productId = $plan->stripe_product_id;

        try {
            foreach ($priceIds as $priceId) {
                $this->stripeCatalogue->archivePrice($priceId);
            }

            if ($productId !== null && $productId !== '') {
                $this->stripeCatalogue->archiveProduct($productId);
            }
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'stripe' => 'Stripe rejected the plan deletion, so nothing was deleted. Check the Stripe connection and try again.',
            ]);
        }
    }
}
