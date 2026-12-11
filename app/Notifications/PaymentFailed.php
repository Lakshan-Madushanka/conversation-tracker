<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a learner that Stripe could not take a payment.
 *
 * Access follows Stripe's dunning state, not this message; the notice exists so
 * a failed renewal is never a silent surprise.
 */
final class PaymentFailed extends Notification
{
    public function __construct(
        public readonly ?string $invoiceId = null,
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
            ->subject('We could not take your Premium payment')
            ->greeting('Hello,')
            ->line('Stripe could not take the latest payment for your Premium subscription.')
            ->line('Premium stays open while Stripe retries the payment. Update your card to keep it from ending.')
            ->action('Manage your plan', route('plans.index'))
            ->line('If the payment keeps failing, the subscription will end and Premium features will lock. Your sessions and notebooks are never removed.');
    }
}
