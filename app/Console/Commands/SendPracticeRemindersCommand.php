<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Reminders\DeliverPracticeReminder;
use App\Enums\ReminderDeliveryResult;
use App\Queries\DuePracticeReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends each learner's reminder once their chosen local time arrives.
 *
 * The run is safe to repeat: delivery reserves the learner's local day first,
 * so a retry or overlapping run is skipped instead of sending a second nudge.
 */
#[Description('Send due practice reminders at each learner\'s chosen local time.')]
#[Signature('reminders:send')]
final class SendPracticeRemindersCommand extends Command
{
    public function handle(
        DuePracticeReminders $due,
        DeliverPracticeReminder $deliver,
    ): int {
        $sent = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($due->read() as $candidate) {
            try {
                $result = $deliver->handle(
                    $candidate['user'],
                    $candidate['local_date'],
                    $candidate['slot_key'],
                    $candidate['kind'],
                    $candidate['missed_date'],
                    $candidate['message_key'],
                );
            } catch (Throwable $exception) {
                $failed++;
                Log::error('Practice reminder evaluation failed.', [
                    'user_id' => (int) $candidate['user']->getKey(),
                    'local_date' => $candidate['local_date'],
                    'error' => $exception->getMessage(),
                ]);

                continue;
            }

            if ($result === ReminderDeliveryResult::Sent) {
                $sent++;
            } elseif ($result === ReminderDeliveryResult::Failed) {
                $failed++;
            } else {
                $skipped++;
            }
        }

        if ($sent > 0 || $failed > 0) {
            Log::info('Practice reminders evaluated.', [
                'sent' => $sent,
                'failed' => $failed,
                'skipped' => $skipped,
            ]);
        }

        $this->info("Sent {$sent} practice reminder(s), skipped {$skipped}, failed {$failed}.");

        return self::SUCCESS;
    }
}
