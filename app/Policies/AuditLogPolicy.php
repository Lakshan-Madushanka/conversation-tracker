<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Who may read the audit trail.
 *
 * The trail can name any account in the installation, so only an active admin
 * may open the viewer. The route's admin middleware and this policy both run:
 * the middleware keeps the whole admin area closed, and the policy is the
 * check the screen itself relies on.
 */
final class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->isAdmin() && ! $user->isSuspended();
    }

    public function view(User $user): bool
    {
        return $user->role->isAdmin() && ! $user->isSuspended();
    }
}
