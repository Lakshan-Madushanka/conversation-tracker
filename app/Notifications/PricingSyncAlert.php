<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells admins the daily pricing sync could not apply everything by itself:
 * either the source file failed, or a rate moved more than the jump guard
 * allows. The old rates stay in place until an admin reviews the change.
 *
 * @param  list<string>  $blocked
 */
final class PricingSyncAlert extends Notification
{
    /**
     * @param  list<string>  $blocked
     */
    public function __construct(
        public readonly ?string $failure = null,
        public readonly array $blocked = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('AI pricing sync needs review');

        if ($this->failure !== null) {
            return $mail
                ->greeting('The daily AI pricing sync failed.')
                ->line($this->failure)
                ->line('Current rates are unchanged. No price was overwritten.')
                ->action('Open AI settings', route('admin.aiSettings.index'));
        }

        $mail->greeting('The daily AI pricing sync held back a change.')
            ->line('These rate changes moved more than the jump guard allows and were not applied:');

        foreach ($this->blocked as $change) {
            $mail->line('• '.$change);
        }

        return $mail
            ->line('Current rates are unchanged. Review the price file, then apply the new rate by hand if it is correct.')
            ->action('Open AI settings', route('admin.aiSettings.index'));
    }
}
