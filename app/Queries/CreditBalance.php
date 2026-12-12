<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\CreditGrant;
use App\Models\User;
use App\Support\NumericString;
use Carbon\CarbonImmutable;

/**
 * Reads of the credit ledger: what a learner has, and whether the plan's own
 * allowance is spent. Every figure is a decimal string so no float ever
 * touches a money or credit amount.
 */
final readonly class CreditBalance
{
    /**
     * Credits across all spendable grants. This can be below zero when a call
     * overshot; it is the ledger's truth, not the learner's number.
     *
     * @return numeric-string
     */
    public function outstanding(User $user, ?CarbonImmutable $now = null): string
    {
        return $this->sum($user, $now, fn (CreditGrant $grant): bool => true);
    }

    /**
     * The balance the learner sees: outstanding credits, never below zero.
     *
     * @return numeric-string
     */
    public function displayed(User $user, ?CarbonImmutable $now = null): string
    {
        $outstanding = $this->outstanding($user, $now);

        return bccomp($outstanding, '0', 8) < 0 ? '0.000000' : $outstanding;
    }

    /** Whether the learner can still start an AI call right now. */
    public function hasCredits(User $user, ?CarbonImmutable $now = null): bool
    {
        return bccomp($this->outstanding($user, $now), '0', 8) > 0;
    }

    /**
     * Whether the plan's own allowance (trial or plan credits, never bought
     * top-ups) is spent. A top-up is only offered once this is true.
     */
    public function planCreditsExhausted(User $user, ?CarbonImmutable $now = null): bool
    {
        $planCredits = $this->sum(
            $user,
            $now,
            fn (CreditGrant $grant): bool => $grant->type->countsTowardsPlanLimit(),
        );

        return bccomp($planCredits, '0', 8) <= 0;
    }

    /**
     * @param  callable(CreditGrant): bool  $filter
     * @return numeric-string
     */
    private function sum(User $user, ?CarbonImmutable $now, callable $filter): string
    {
        $total = '0.000000';

        CreditGrant::query()
            ->ownedBy($user->getKey())
            ->spendable($now)
            ->each(function (CreditGrant $grant) use (&$total, $filter): void {
                if ($filter($grant)) {
                    $total = bcadd($total, NumericString::of($grant->credits_remaining), 8);
                }
            });

        return $total;
    }
}
