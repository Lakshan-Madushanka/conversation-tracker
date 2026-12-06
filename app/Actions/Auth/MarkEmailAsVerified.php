<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;

/**
 * Marks the address as verified and fires the same event Laravel's built-in
 * verification would, so anything listening downstream keeps working.
 */
final class MarkEmailAsVerified
{
    public function handle(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        $user->markEmailAsVerified();

        event(new Verified($user));
    }
}
