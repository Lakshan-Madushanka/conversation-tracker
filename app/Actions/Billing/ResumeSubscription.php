<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\User;
use App\Support\StripeBilling;
use Illuminate\Validation\ValidationException;
use Laravel\Cashier\Subscription;

/**
 * Reverses a cancellation while the paid period is still running.
 */
final readonly class ResumeSubscription
{
    public function __construct(
        private StripeBilling $billing,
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

        $this->recordAudit->handle(
            actorType: AuditActorType::User,
            action: AuditAction::BillingResumed,
            actor: $user,
            subject: $user,
            newValues: ['plan' => $user->currentPlan()?->value],
        );
    }
}
