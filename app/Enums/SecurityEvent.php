<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The sensitive account changes that deserve a security notice. Each case is
 * the event's stored value and knows the calm subject its email carries.
 *
 * Connected-account and two-factor events will join this set without a schema
 * change.
 */
enum SecurityEvent: string
{
    case PasswordChanged = 'password_changed';

    case PasswordReset = 'password_reset';

    case EmailChangeRequested = 'email_change_requested';

    case EmailChanged = 'email_changed';

    case AccountDeletionRequested = 'account_deletion_requested';

    case AccountRestored = 'account_restored';

    case NewDeviceSignIn = 'new_device_sign_in';

    /** The subject line of the notice email. */
    public function subject(): string
    {
        return match ($this) {
            self::PasswordChanged => 'Your password was changed',
            self::PasswordReset => 'Your password was reset',
            self::EmailChangeRequested => 'Email change requested',
            self::EmailChanged => 'Your email address was changed',
            self::AccountDeletionRequested => 'Your account is scheduled for deletion',
            self::AccountRestored => 'Your account was restored',
            self::NewDeviceSignIn => 'New sign-in to your account',
        };
    }
}
