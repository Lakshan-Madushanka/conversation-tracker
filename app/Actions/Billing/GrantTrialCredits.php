<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\CreditGrantType;
use App\Models\CreditGrant;
use App\Models\User;

/**
 * Gives the card-free trial its 250 credits, valued at the Starter rate and
 * expiring when the trial does. The grant belongs to the trial, not to any
 * Stripe object, so it carries no reference.
 */
final readonly class GrantTrialCredits
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function handle(User $user): void
    {
        $trialAlreadyFunded = CreditGrant::query()
            ->ownedBy($user->getKey())
            ->where('type', CreditGrantType::Trial)
            ->exists();

        if ($trialAlreadyFunded) {
            return;
        }

        $grant = CreditGrant::query()->forceCreate([
            'user_id' => $user->getKey(),
            'type' => CreditGrantType::Trial,
            'credits' => (string) config('billing.trial.credits'),
            'credits_remaining' => (string) config('billing.trial.credits'),
            'credit_value' => (string) config('billing.trial.credit_value'),
            'stripe_ref' => null,
            'expires_at' => $user->trial_ends_at ?? now()->addDays(
                (int) config('billing.trial.days'),
            ),
        ]);

        $this->recordAudit->handle(
            actorType: AuditActorType::User,
            action: AuditAction::CreditGranted,
            actor: $user,
            subject: $grant,
            newValues: [
                'type' => CreditGrantType::Trial->value,
                'credits' => $grant->credits,
                'credit_value' => $grant->credit_value,
                'expires_at' => $grant->expires_at->toIso8601String(),
            ],
        );
    }
}
