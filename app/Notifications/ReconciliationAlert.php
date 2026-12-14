<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells admins the daily Stripe reconciliation did not add up.
 *
 * The message names the totals and the differences in plain words, so an
 * admin can decide whether a webhook was missed, a refund landed late, or
 * Stripe and the ledger disagree for another reason.
 *
 * @param  list<string>  $mismatches
 */
final class ReconciliationAlert extends Notification
{
    /**
     * @param  list<string>  $mismatches
     */
    public function __construct(
        public readonly ?string $failure = null,
        public readonly array $mismatches = [],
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
        $mail = (new MailMessage)->subject('Stripe reconciliation needs review');

        if ($this->failure !== null) {
            return $mail
                ->greeting('The daily Stripe reconciliation failed.')
                ->line($this->failure)
                ->line('No financial rows were changed by the failure.');
        }

        $mail = $mail
            ->greeting('The daily Stripe reconciliation found a difference.')
            ->line('The ledger and Stripe do not agree for this day:');

        foreach ($this->mismatches as $mismatch) {
            $mail->line('- '.$mismatch);
        }

        return $mail->line('Review the finance dashboard before acting.');
    }
}
