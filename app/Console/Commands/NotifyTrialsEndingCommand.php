<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\TrialEndingSoon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Sends the day-5 notice so the end of a trial is never a surprise.
 *
 * Only a learner still on the generic trial is reached: one with no
 * subscription, an end date inside the reminder window and no earlier notice.
 * The stamp is written after the notification, so a failed send is retried on
 * the next run rather than lost.
 */
#[Description('Notify learners whose free Premium trial ends in two days.')]
#[Signature('billing:notify-trials-ending')]
final class NotifyTrialsEndingCommand extends Command
{
    public function handle(): int
    {
        $now = now();
        $horizon = $now->copy()->addDays((int) config('billing.trial.reminder_days'));

        $sent = 0;

        User::query()
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '>', $now)
            ->where('trial_ends_at', '<=', $horizon)
            ->whereNull('trial_ending_notified_at')
            ->whereDoesntHave('subscriptions')
            ->lazyById(100)
            ->each(function (User $user) use (&$sent): void {
                $endsAt = $user->trial_ends_at;

                if ($endsAt === null) {
                    return;
                }

                $user->notify(new TrialEndingSoon($endsAt));

                $user->forceFill(['trial_ending_notified_at' => now()])->save();

                $sent++;
            });

        $this->info("Sent {$sent} trial-ending notice(s).");

        return self::SUCCESS;
    }
}
