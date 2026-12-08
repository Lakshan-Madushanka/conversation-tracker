<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Gives an existing account the administrator role.
 *
 * This is the only write that raises an account, and it is reached from the
 * command line alone: no request, form or import can ask for it. It changes one
 * column on one account and touches no learning data, so promoting someone never
 * reads or moves what they have saved.
 */
final readonly class PromoteAccountToAdmin
{
    public function handle(User $account): void
    {
        $account->forceFill(['role' => UserRole::Admin])->save();
    }
}
