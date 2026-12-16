<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\BillingEvent;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\BillingNotice;
use App\Support\BillingPeriod;
use App\Support\StripeBilling;
use Illuminate\Validation\ValidationException;
use Laravel\Cashier\Subscription;

/**
 * Moves an active subscription up at once or schedules a move down.
 *
 * An upgrade is prorated and takes effect immediately. A downgrade is written
 * to pending_plan and applied on the invoice.upcoming webhook, so the higher
 * plan, and its credits, stay in force until the paid period ends.
 */
final readonly class ChangePlan
{
    public function __construct(
        private StripeBilling $billing,
        private RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException when there is no subscription to change
     */
    public function handle(User $user, SubscriptionPlan $plan): void
    {
        $subscription = $user->subscription('default');

        if (! $subscription instanceof Subscription || $subscription->ended()) {
            throw ValidationException::withMessages([
                'plan' => 'Start a subscription before changing plans.',
            ]);
        }

        if (! $plan->is_active) {
            throw ValidationException::withMessages([
                'plan' => 'This plan is not available yet.',
            ]);
        }

        if (! $plan->isConfigured()) {
            throw ValidationException::withMessages([
                'plan' => 'This plan is not available yet.',
            ]);
        }

        $current = $user->currentPlan();

        if (! $current instanceof SubscriptionPlan) {
            throw ValidationException::withMessages([
                'plan' => 'The current plan could not be recognised.',
            ]);
        }

        if ($current->is($plan)) {
            throw ValidationException::withMessages([
                'plan' => 'You are already on this plan.',
            ]);
        }

        if ($plan->isUpgradeFrom($current)) {
            $this->billing->change($user, $plan, prorate: true);

            $user->forceFill(['pending_plan' => null])->save();

            $this->recordAudit->handle(
                actorType: AuditActorType::User,
                action: AuditAction::BillingPlanChanged,
                actor: $user,
                subject: $user,
                oldValues: ['plan' => $current->slug],
                newValues: ['plan' => $plan->slug, 'prorated' => true],
            );

            $user->notify(new BillingNotice(
                event: BillingEvent::PlanUpgraded,
                planName: $plan->name,
                previousPlanName: $current->name,
            ));

            return;
        }

        $user->forceFill(['pending_plan' => $plan->slug])->save();

        $this->recordAudit->handle(
            actorType: AuditActorType::User,
            action: AuditAction::BillingDowngradeScheduled,
            actor: $user,
            subject: $user,
            oldValues: ['plan' => $current->slug],
            newValues: ['pending_plan' => $plan->slug],
        );

        $user->notify(new BillingNotice(
            event: BillingEvent::PlanDowngradeScheduled,
            renewsAt: BillingPeriod::endsAt($user),
            planName: $plan->name,
            previousPlanName: $current->name,
        ));
    }
}
