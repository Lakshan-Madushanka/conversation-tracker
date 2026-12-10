<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\SecurityEvent;
use App\Models\AdminAccountAction;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Validation\ValidationException;

/**
 * Marks a learner's existing email address as verified on the operator's
 * instruction.
 */
final class MarkEmailVerifiedByAdmin
{
    /**
     * @throws ValidationException when the address is already verified
     */
    public function handle(User $target, User $actor): void
    {
        if ($target->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => 'This email address is already verified.',
            ]);
        }

        $target->forceFill([
            'email_verified_at' => now(),
        ])->save();

        AdminAccountAction::query()->create([
            'actor_id' => $actor->getKey(),
            'target_id' => $target->getKey(),
            'target_email' => $target->email,
            'action' => 'email_marked_verified',
        ]);

        $target->notify(new SecurityNotice(SecurityEvent::EmailVerifiedByAdmin));
    }
}
