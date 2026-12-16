<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BillingEvent;
use App\Models\User;
use App\Notifications\BillingNotice;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Sends the day-5 notice so the end of a trial is never a surprise.
 *
 * Only a learner still on the generic trial is reached: one with no
 * subscription, an end date inside the reminder window and no earlier notice.
 * The notice is delivered during the run rather than queued, and the stamp is
 * written only after it succeeds, so a failed send is retried on the next run
 * instead of being lost behind a worker that may not deliver it at all.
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

                Notification::sendNow($user, new BillingNotice(
                    event: BillingEvent::TrialEndingSoon,
                    endsAt: $endsAt,
                ));

                $user->forceFill(['trial_ending_notified_at' => now()])->save();

                $sent++;
            });

        $this->info("Sent {$sent} trial-ending notice(s).");

        return self::SUCCESS;
    }
}
