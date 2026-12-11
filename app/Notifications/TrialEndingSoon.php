<?php

declare(strict_types=1);

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The day-5 notice that keeps the end of the trial from being a surprise.
 */
final class TrialEndingSoon extends Notification
{
    public function __construct(
        public readonly CarbonInterface $endsAt,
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
            ->subject('Your free Premium trial ends soon')
            ->greeting('Hello,')
            ->line('Your free trial ends on '.$this->endsAt->format('j M Y').'.')
            ->line('After that, Review and Progress lock until you subscribe. Your sessions, notebooks, Collections and export stay available.')
            ->action('Choose a plan', route('plans.index'))
            ->line('Pick a plan before the trial ends to keep Premium without a break.');
    }
}
