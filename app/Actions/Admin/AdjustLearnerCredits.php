<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\CreditGrantType;
use App\Models\CreditGrant;
use App\Models\User;
use App\Support\CreditValuation;
use App\Support\NumericString;
use Carbon\CarbonImmutable;

/**
 * Adds an admin's correction or goodwill grant to a learner's credit ledger.
 *
 * The credits join the current allowance period, so they expire with the plan
 * credits they sit beside. A negative amount records a debt the same way a
 * drawn grant does, rather than editing a grant that history already used.
 * The reason is mandatory and travels with the audit row, so no money or
 * credit moves without a stated cause.
 */
final readonly class AdjustLearnerCredits
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function handle(User $actor, User $learner, string $credits, string $reason): CreditGrant
    {
        $credits = NumericString::of($credits);

        $grant = CreditGrant::query()->forceCreate([
            'user_id' => $learner->getKey(),
            'type' => CreditGrantType::Adjustment,
            'credits' => $credits,
            'credits_remaining' => $credits,
            'credit_value' => CreditValuation::current($learner),
            'stripe_ref' => null,
            'expires_at' => $this->periodEnd($learner),
        ]);

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::CreditAdjusted,
            actor: $actor,
            subject: $grant,
            newValues: [
                'user_id' => $learner->getKey(),
                'type' => CreditGrantType::Adjustment->value,
                'credits' => $grant->credits,
                'credit_value' => $grant->credit_value,
                'expires_at' => $grant->expires_at->toIso8601String(),
            ],
            properties: ['reason' => $reason],
        );

        return $grant;
    }

    /**
     * An adjustment belongs to the period its learner is in, exactly like a
     * top-up. With no live allowance it lives for a month.
     */
    private function periodEnd(User $learner): CarbonImmutable
    {
        $allowanceEnd = CreditGrant::query()
            ->ownedBy($learner->getKey())
            ->spendable()
            ->where(fn ($query) => $query
                ->where('type', CreditGrantType::Trial)
                ->orWhere('type', CreditGrantType::Plan))
            ->max('expires_at');

        if (is_string($allowanceEnd)) {
            return CarbonImmutable::parse($allowanceEnd);
        }

        if ($learner->trial_ends_at !== null) {
            return CarbonImmutable::instance($learner->trial_ends_at);
        }

        return CarbonImmutable::now()->addMonth();
    }
}
