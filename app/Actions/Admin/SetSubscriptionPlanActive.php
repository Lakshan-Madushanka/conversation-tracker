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
 * Opens or closes a plan for new subscribers.
 *
 * Turning a plan on puts it in the learner catalogue; turning it off is
 * refused while anyone still pays for it, because a deactivated plan with
 * live subscriptions strands its members at renewal with nothing to move to.
 * Existing subscriptions are never touched by this switch.
 */
final readonly class SetSubscriptionPlanActive
{
    public function __construct(
        private PlanCatalogue $catalogue,
        private RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException when the plan cannot leave the catalogue
     */
    public function handle(User $actor, SubscriptionPlan $plan, bool $active): void
    {
        if ($plan->is_active === $active) {
            return;
        }

        if (! $active) {
            $subscribers = $this->catalogue->activeSubscriptionCount($plan);

            if ($subscribers > 0) {
                throw ValidationException::withMessages([
                    'is_active' => 'This plan still has '.$subscribers
                        .' active subscription'.($subscribers === 1 ? '' : 's').
                        '. It can be deactivated once they end.',
                ]);
            }
        }

        $plan->forceFill(['is_active' => $active])->save();

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: $active ? AuditAction::AdminPlanActivated : AuditAction::AdminPlanDeactivated,
            actor: $actor,
            subject: $plan,
            oldValues: ['is_active' => ! $active],
            newValues: ['is_active' => $active],
        );
    }
}
