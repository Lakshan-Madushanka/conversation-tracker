<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * The one-time link that proves the learner owns the address they asked to
 * move to.
 *
 * It is delivered on demand to that new address, never to the current one,
 * and expires after sixty minutes.
 */
final class VerifyPendingEmail extends Notification
{
    public function __construct(
        private readonly User $user,
        private readonly string $pendingEmail,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * The notifiable is an `AnonymousNotifiable` because this mail is sent on
     * demand to the pending address, never to the signed-in user.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute(
            'settings.account.email.confirm',
            now()->addMinutes(60),
            ['id' => $this->user->id, 'hash' => sha1($this->pendingEmail)],
        );

        return (new MailMessage)
            ->subject('Confirm your new email address')
            ->greeting('Hello '.$this->user->name.',')
            ->line('Confirm that '.$this->pendingEmail.' belongs to you to make it your sign-in address.')
            ->action('Confirm email address', $url)
            ->line('This link expires in 60 minutes. Your current address stays active until then.');
    }
}
