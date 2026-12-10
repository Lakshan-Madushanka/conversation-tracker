<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\SecurityEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email sent when something sensitive changes on an account, or when a
 * device signs in for the first time.
 *
 * It names the event, the moment and the context the learner needs to judge
 * it, and never carries a token, hash, password or recovery secret.
 */
final class SecurityNotice extends Notification
{
    public function __construct(
        public readonly SecurityEvent $event,
        public readonly ?string $device = null,
        public readonly ?string $ip = null,
        public readonly ?CarbonImmutable $purgeAt = null,
        public readonly ?string $pendingEmail = null,
        public readonly ?string $recipientName = null,
        public readonly ?string $provider = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * The "email changed" notice goes to the address that just left, so the
     * notifiable is sometimes anonymous; the name then comes from the event.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->event->subject())
            ->greeting('Hello '.$this->greetingName($notifiable).',');

        foreach ($this->lines() as $line) {
            $message->line($line);
        }

        if ($this->warnsToChangePassword()) {
            $message->line('If this was not you, change your password immediately.');
        }

        return $message;
    }

    /**
     * @return list<string>
     */
    private function lines(): array
    {
        $when = now()->format('j M Y, H:i');

        return match ($this->event) {
            SecurityEvent::PasswordChanged => [
                'Your password was changed on '.$when.'.',
            ],
            SecurityEvent::PasswordReset => [
                'Your password was reset from a recovery link on '.$when.'.',
            ],
            SecurityEvent::EmailChangeRequested => [
                'We received a request to change the email address on your account to '
                    .($this->pendingEmail ?? 'a new address').'.',
                'Your current address stays active until the new address confirms.',
            ],
            SecurityEvent::EmailChanged => [
                'The email address on your account was changed on '.$when.'.',
                'This address is no longer the sign-in address for the account.',
            ],
            SecurityEvent::AccountDeletionRequested => [
                'Your account was locked on '.$when.' and is scheduled for permanent deletion on '
                    .($this->purgeAt?->format('j M Y') ?? 'a later date').'.',
                'Sign in with your password before then to restore it.',
            ],
            SecurityEvent::AccountRestored => [
                'Your account was restored on '.$when.'.',
            ],
            SecurityEvent::NewDeviceSignIn => array_values(array_filter([
                'A new device signed in to your account on '.$when.'.',
                $this->device === null ? null : 'Device: '.$this->device.'.',
                $this->ip === null ? null : 'IP address: '.$this->ip.'.',
            ])),
            SecurityEvent::SocialAccountConnected => [
                ($this->provider ?? 'A sign-in provider').' was connected to your account on '.$when.'.',
                'You can disconnect it from Settings > Security.',
            ],
            SecurityEvent::SocialAccountDisconnected => [
                ($this->provider ?? 'A sign-in provider').' was disconnected from your account on '.$when.'.',
            ],
            SecurityEvent::TwoFactorEnabled => [
                'Two-factor authentication was turned on on '.$when.'.',
                'You will now need your authenticator app or a recovery code to sign in.',
            ],
            SecurityEvent::TwoFactorDisabled => [
                'Two-factor authentication was turned off on '.$when.'.',
                'Your password alone now signs you in.',
            ],
            SecurityEvent::TwoFactorRecoveryCodesRegenerated => [
                'Your two-factor recovery codes were regenerated on '.$when.'.',
                'The previous codes no longer work.',
            ],
            SecurityEvent::AccountSuspended => [
                'Your account was made inactive on '.$when.'.',
                'You were signed out of your devices and cannot sign in while it is inactive.',
                'If this was unexpected, contact support.',
            ],
            SecurityEvent::AccountReinstated => [
                'Your account is active again as of '.$when.'.',
                'You can sign in as before.',
            ],
            SecurityEvent::PromotedToAdmin => [
                'An administrator changed your account role on '.$when.'.',
                'You now have admin access to this service.',
            ],
            SecurityEvent::DemotedFromAdmin => [
                'An administrator changed your account role on '.$when.'.',
                'You no longer have admin access.',
            ],
            SecurityEvent::EmailVerifiedByAdmin => [
                'An administrator confirmed your email address on '.$when.'.',
                'You can sign in with this address.',
            ],
            SecurityEvent::TwoFactorRemovedByAdmin => [
                'An administrator removed two-factor authentication from your account on '.$when.'.',
                'You can turn it on again from Settings > Security.',
            ],
        };
    }

    private function greetingName(object $notifiable): string
    {
        if ($notifiable instanceof User) {
            return $notifiable->name;
        }

        return $this->recipientName ?? 'there';
    }

    private function warnsToChangePassword(): bool
    {
        return in_array($this->event, [
            SecurityEvent::PasswordChanged,
            SecurityEvent::PasswordReset,
            SecurityEvent::EmailChangeRequested,
            SecurityEvent::EmailChanged,
            SecurityEvent::AccountDeletionRequested,
            SecurityEvent::NewDeviceSignIn,
            SecurityEvent::TwoFactorDisabled,
            SecurityEvent::TwoFactorRecoveryCodesRegenerated,
            SecurityEvent::TwoFactorRemovedByAdmin,
        ], true);
    }
}
