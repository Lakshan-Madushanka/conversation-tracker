<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Notifications\VerifyPendingEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Starts moving an account to a new address.
 *
 * The current address and its verified state stay untouched until the new
 * address confirms, so a typo cannot lock the learner out. The old address is
 * told to expect the change; the new address receives the one-time link.
 */
final class RequestEmailChange
{
    /**
     * @return string the normalized address the link was sent to
     *
     * @throws ValidationException when the address is the current one or is held elsewhere
     */
    public function handle(User $user, string $email): string
    {
        $email = Str::lower(trim($email));

        if ($email === $user->email) {
            throw ValidationException::withMessages([
                'email' => 'This is already your email address.',
            ]);
        }

        if ($email === $user->pending_email) {
            $this->sendVerification($user, $email);

            return $email;
        }

        $this->ensureAvailable($user, $email);

        try {
            $user->forceFill(['pending_email' => $email])->save();
        } catch (UniqueConstraintViolationException) {
            throw $this->unavailable();
        }

        $user->notify(new SecurityNotice(
            SecurityEvent::EmailChangeRequested,
            pendingEmail: $email,
        ));

        $this->sendVerification($user, $email);

        return $email;
    }

    /**
     * @throws ValidationException
     */
    private function ensureAvailable(User $user, string $email): void
    {
        $heldElsewhere = User::query()
            ->where('id', '!=', $user->getKey())
            ->where(fn ($query) => $query
                ->where('email', $email)
                ->orWhere('pending_email', $email))
            ->exists();

        if ($heldElsewhere) {
            throw $this->unavailable();
        }
    }

    private function sendVerification(User $user, string $email): void
    {
        Notification::route('mail', $email)->notify(
            new VerifyPendingEmail($user, $email),
        );
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages([
            'email' => 'That email address is already in use.',
        ]);
    }
}
