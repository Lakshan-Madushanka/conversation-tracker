<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells admins that moving subscribers to a plan's new price exhausted its
 * automatic retries. The old price stays valid for renewals until an admin
 * retries the move from the Plans screen.
 */
final class PlanPriceSyncFailed extends Notification
{
    public function __construct(
        public readonly string $planName,
        public readonly int $remaining,
        public readonly string $failure,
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
        return (new MailMessage)
            ->subject('Plan price sync failed')
            ->greeting('The subscriber price move for '.$this->planName.' failed.')
            ->line('Still on an old price: '.$this->remaining.' subscriber'.($this->remaining === 1 ? '' : 's').'.')
            ->line('Automatic retries have stopped. They keep renewing at the old price until the move succeeds.')
            ->line('Last error: '.$this->failure)
            ->action('Open plans', route('admin.plans.index'));
    }
}
