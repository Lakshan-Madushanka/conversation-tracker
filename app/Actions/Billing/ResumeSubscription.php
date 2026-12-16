<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\BillingEvent;
use App\Models\User;
use App\Notifications\BillingNotice;
use App\Support\StripeBilling;
use App\Support\StripeCatalogue;
use Illuminate\Validation\ValidationException;
use Laravel\Cashier\Subscription;

/**
 * Reverses a cancellation while the paid period is still running.
 *
 * When the subscription sits on a price the plan has since superseded, it is
 * swapped to the plan's current price without proration after the resume so a
 * subscriber who chooses to stay is not left billed at an old amount.
 */
final readonly class ResumeSubscription
{
    public function __construct(
        private StripeBilling $billing,
        private StripeCatalogue $catalogue,
        private RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException when there is no cancellation to undo
     */
    public function handle(User $user): void
    {
        $subscription = $user->subscription('default');

        if (! $subscription instanceof Subscription || ! $subscription->onGracePeriod()) {
            throw ValidationException::withMessages([
                'subscription' => 'There is no cancelled subscription to resume.',
            ]);
        }

        $this->billing->resume($user);

        $plan = $user->currentPlan();
        $currentPriceId = $plan?->stripePriceId();

        if ($currentPriceId !== null && $currentPriceId !== $subscription->stripe_price) {
            $this->catalogue->moveSubscriptionToPrice($subscription, $currentPriceId);
        }

        $this->recordAudit->handle(
            actorType: AuditActorType::User,
            action: AuditAction::BillingResumed,
            actor: $user,
            subject: $user,
            newValues: ['plan' => $user->currentPlan()?->slug],
        );

        $user->notify(new BillingNotice(
            event: BillingEvent::SubscriptionResumed,
            planName: $plan?->name,
        ));
    }
}
