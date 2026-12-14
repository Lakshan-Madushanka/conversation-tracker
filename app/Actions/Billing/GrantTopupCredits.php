<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\CreditGrantType;
use App\Models\CreditGrant;
use App\Models\User;
use App\Support\CreditValuation;
use Carbon\CarbonImmutable;

/**
 * Funds the credit grant a paid top-up bought.
 *
 * The webhook calls this once per completed Checkout session whose metadata
 * says top-up. The session id is stored as the grant's Stripe reference, so a
 * replayed delivery finds the grant and funds nothing again. The credits cost
 * what the learner's plan charges per credit and die with the billing period,
 * exactly like the spec's expiry rule.
 */
final readonly class GrantTopupCredits
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param  array<string, mixed>  $session */
    public function handle(User $user, array $session): void
    {
        $sessionId = isset($session['id']) && is_string($session['id'])
            ? $session['id']
            : null;

        if ($sessionId === null) {
            return;
        }

        $alreadyFunded = CreditGrant::query()
            ->where('type', CreditGrantType::Topup)
            ->where('stripe_ref', $sessionId)
            ->exists();

        if ($alreadyFunded) {
            return;
        }

        $credits = (string) config('billing.topup.credits');

        $grant = CreditGrant::query()->forceCreate([
            'user_id' => $user->getKey(),
            'type' => CreditGrantType::Topup,
            'credits' => $credits,
            'credits_remaining' => $credits,
            'credit_value' => CreditValuation::current($user),
            'stripe_ref' => $sessionId,
            'expires_at' => $this->periodEnd($user),
        ]);

        $this->recordAudit->handle(
            actorType: AuditActorType::Stripe,
            action: AuditAction::CreditGranted,
            subject: $grant,
            newValues: [
                'type' => CreditGrantType::Topup->value,
                'credits' => $grant->credits,
                'credit_value' => $grant->credit_value,
                'stripe_ref' => $sessionId,
                'expires_at' => $grant->expires_at->toIso8601String(),
            ],
        );
    }

    /**
     * The top-up lives as long as the period it bought credits into. The
     * learner's live allowance grants carry that period end (the plan grant is
     * funded to the invoice's period, the trial grant to the trial's end).
     */
    private function periodEnd(User $user): CarbonImmutable
    {
        $allowanceEnd = CreditGrant::query()
            ->ownedBy($user->getKey())
            ->spendable()
            ->where(fn ($query) => $query
                ->where('type', CreditGrantType::Trial)
                ->orWhere('type', CreditGrantType::Plan))
            ->max('expires_at');

        if (is_string($allowanceEnd)) {
            return CarbonImmutable::parse($allowanceEnd);
        }

        if ($user->trial_ends_at !== null) {
            return CarbonImmutable::instance($user->trial_ends_at);
        }

        return CarbonImmutable::now()->addMonth();
    }
}
