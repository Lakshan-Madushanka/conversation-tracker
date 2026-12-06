<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;

/**
 * Sends the learner a fresh verification link. Throttling is handled by the
 * route, so the action itself only sends.
 */
final class SendEmailVerification
{
    public function handle(User $user): void
    {
        $user->sendEmailVerificationNotification();
    }
}
