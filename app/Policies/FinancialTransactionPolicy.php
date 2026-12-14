<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Who may read the money ledger and its reports.
 *
 * Finance is the one area where a hidden menu item is not enough: every report
 * and export asks this policy on the server, so a learner typing an address
 * reaches the same plain refusal as a missing link. A suspended admin is
 * refused as well, because the payment and margin figures stay admin-only even
 * before the account is reinstated.
 */
final class FinancialTransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function view(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    /** Downloading a transaction or daily-summary CSV. */
    public function export(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    /** Manually adjusting a learner's credits, with a mandatory reason. */
    public function adjustCredits(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    private function isActiveAdmin(User $user): bool
    {
        return $user->role->isAdmin() && ! $user->isSuspended();
    }
}
