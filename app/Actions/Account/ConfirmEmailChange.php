<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Completes an email change once the signed link proves ownership of the new
 * address.
 *
 * If another account took the address in the meantime, the request is dropped
 * calmly and the current address is kept. Old recovery tokens for the leaving
 * address are burned, and the old address is told the change happened.
 */
final class ConfirmEmailChange
{
    public function handle(User $user): bool
    {
        $pending = $user->pending_email;

        if ($pending === null) {
            return false;
        }

        $heldElsewhere = User::query()
            ->where('id', '!=', $user->getKey())
            ->where(fn ($query) => $query
                ->where('email', $pending)
                ->orWhere('pending_email', $pending))
            ->exists();

        if ($heldElsewhere) {
            $user->forceFill(['pending_email' => null])->save();

            return false;
        }

        $oldEmail = $user->email;

        try {
            $user->forceFill([
                'email' => $pending,
                'email_verified_at' => now(),
                'pending_email' => null,
            ])->save();
        } catch (UniqueConstraintViolationException) {
            $user->forceFill([
                'email' => $oldEmail,
                'pending_email' => null,
            ])->save();

            return false;
        }

        // A reset link sent to the address that just left must not be able to
        // reset whichever account takes it next.
        DB::table('password_reset_tokens')
            ->where('email', $oldEmail)
            ->delete();

        Notification::route('mail', $oldEmail)->notify(
            new SecurityNotice(SecurityEvent::EmailChanged, recipientName: $user->name),
        );

        return true;
    }
}
