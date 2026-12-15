<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Queries\PlanCatalogue;
use Illuminate\Validation\ValidationException;

/**
 * Removes a plan from the catalogue for good.
 *
 * Deletion is refused while subscriptions still ride the plan, and the
 * features go with the row through the migration's cascade — history is
 * refused, not cascaded. A learner's pending_plan mirror may outlive the plan;
 * the renewal job treats an unknown slug as nothing to apply.
 */
final readonly class DeleteSubscriptionPlan
{
    public function __construct(
        private PlanCatalogue $catalogue,
        private RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException when the plan still has subscribers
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

        $plan->delete();

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::AdminPlanDeleted,
            actor: $actor,
            oldValues: $snapshot,
        );
    }
}
