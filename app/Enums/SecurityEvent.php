<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The sensitive account changes that deserve a security notice. Each case is
 * the event's stored value and knows the calm subject its email carries.
 *
 * Two-factor events will join this set without a schema change.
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

    case SocialAccountConnected = 'social_account_connected';

    case SocialAccountDisconnected = 'social_account_disconnected';

    case TwoFactorEnabled = 'two_factor_enabled';

    case TwoFactorDisabled = 'two_factor_disabled';

    case TwoFactorRecoveryCodesRegenerated = 'two_factor_recovery_codes_regenerated';

    case AccountSuspended = 'account_suspended';

    case AccountReinstated = 'account_reinstated';

    case PromotedToAdmin = 'promoted_to_admin';

    case DemotedFromAdmin = 'demoted_from_admin';

    case EmailVerifiedByAdmin = 'email_verified_by_admin';

    case TwoFactorRemovedByAdmin = 'two_factor_removed_by_admin';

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
            self::SocialAccountConnected => 'A sign-in method was connected',
            self::SocialAccountDisconnected => 'A sign-in method was disconnected',
            self::TwoFactorEnabled => 'Two-factor authentication was turned on',
            self::TwoFactorDisabled => 'Two-factor authentication was turned off',
            self::TwoFactorRecoveryCodesRegenerated => 'Your recovery codes were regenerated',
            self::AccountSuspended => 'Your account is not active',
            self::AccountReinstated => 'Your account is active again',
            self::PromotedToAdmin => 'Your account role was changed',
            self::DemotedFromAdmin => 'Your account role was changed',
            self::EmailVerifiedByAdmin => 'Your email address was confirmed',
            self::TwoFactorRemovedByAdmin => 'Two-factor authentication was removed',
        };
    }
}
