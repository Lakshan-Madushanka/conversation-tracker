<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\ReminderDeliveryKind;
use App\Models\User;
use App\Support\ReminderMessages;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The gentle daily invite to start today's review.
 *
 * It is mail-only on purpose: the in-app inbox belongs to billing notices, and
 * practice nudges must not appear there. No study content or learner detail is
 * carried, so the message is safe on a shared device.
 */
final class PracticeReminder extends Notification
{
    public function __construct(
        public readonly ReminderDeliveryKind $kind = ReminderDeliveryKind::Reminder,
        public readonly ?string $messageKey = null,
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
        $message = (new MailMessage)
            ->subject($this->subject())
            ->greeting('Hello, '.$this->greetingName($notifiable).'.');

        foreach ($this->lines() as $line) {
            $message->line($line);
        }

        return $message->action('Start today\'s review', route('review.index'));
    }

    private function subject(): string
    {
        return match ($this->kind) {
            ReminderDeliveryKind::Reminder => 'A gentle reminder to practise your English',
            ReminderDeliveryKind::FollowUp => 'A gentle nudge to come back',
            ReminderDeliveryKind::Combined => 'A gentle reminder and a warm welcome back',
        };
    }

    /**
     * The ordinary invite is a single gentle line; a follow-up leads with the
     * missed-day encouragement and its motivational message, and a combined
     * nudge also carries today's review invitation so one mail covers both.
     *
     * @return list<string>
     */
    private function lines(): array
    {
        if ($this->kind === ReminderDeliveryKind::Reminder) {
            return [
                'This is your gentle nudge to start today\'s daily review.',
                'A few minutes is enough, and you can stop whenever you like.',
            ];
        }

        $lines = [
            'It has been a little while since your last practice, and today is a lovely day to begin again.',
        ];

        $message = ReminderMessages::text($this->messageKey);

        if ($message !== null) {
            $lines[] = $message;
        }

        if ($this->kind === ReminderDeliveryKind::Combined) {
            $lines[] = 'This is your gentle nudge to start today\'s daily review.';
        }

        $lines[] = 'A few minutes is enough, and you can stop whenever you like.';

        return $lines;
    }

    private function greetingName(object $notifiable): string
    {
        if ($notifiable instanceof User) {
            return $notifiable->name;
        }

        return 'there';
    }
}
