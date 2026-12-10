<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Models\AdminAccountAction;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Sends the existing password-reset email to an account on behalf of the
 * operator, without revealing whether anything else changed.
 */
final class SendPasswordResetLinkToAccount
{
    /**
     * @throws ValidationException when the account cannot receive a reset link
     */
    public function handle(User $target, User $actor): void
    {
        if ($target->isPendingDeletion()) {
            throw ValidationException::withMessages([
                'email' => 'This account is pending deletion and cannot receive a reset link.',
            ]);
        }

        Password::sendResetLink(['email' => $target->email]);

        AdminAccountAction::query()->create([
            'actor_id' => $actor->getKey(),
            'target_id' => $target->getKey(),
            'target_email' => $target->email,
            'action' => 'password_reset_link_sent',
        ]);
    }
}
