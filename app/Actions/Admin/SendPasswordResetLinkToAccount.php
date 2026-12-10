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

        $status = Password::sendResetLink(['email' => $target->email]);

        if ($status === Password::RESET_THROTTLED) {
            throw ValidationException::withMessages([
                'email' => 'A reset link was sent recently. Please wait a moment before trying again.',
            ]);
        }

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages([
                'email' => 'The reset link could not be sent right now. Please try again.',
            ]);
        }

        AdminAccountAction::query()->create([
            'actor_id' => $actor->getKey(),
            'target_id' => $target->getKey(),
            'target_email' => $target->email,
            'action' => 'password_reset_link_sent',
        ]);
    }
}
