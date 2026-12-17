<?php

declare(strict_types=1);

namespace App\Actions\Reminders;

use App\Enums\ReminderDeliveryKind;
use App\Enums\ReminderDeliveryResult;
use App\Enums\ReminderDeliveryStatus;
use App\Models\ReminderDelivery;
use App\Models\User;
use App\Notifications\PracticeReminder;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * The one boundary between due evaluation and delivering a practice reminder.
 *
 * A learner's local day is reserved before sending, so a retry or overlapping
 * run can never send two nudges for the same day. Delivery is synchronous so
 * the stored result says what really happened; failures are recorded with a
 * bounded retry instead of being lost or duplicated.
 */
final readonly class DeliverPracticeReminder
{
    public function handle(
        User $user,
        string $localDate,
        string $slotKey,
        ReminderDeliveryKind $kind = ReminderDeliveryKind::Reminder,
        ?string $missedDate = null,
        ?string $messageKey = null,
    ): ReminderDeliveryResult {
        if (! $user->canReceivePracticeReminders()) {
            return ReminderDeliveryResult::Skipped;
        }

        $delivery = ReminderDelivery::query()
            ->where('user_id', (int) $user->getKey())
            ->where('local_date', $localDate)
            ->first();

        if ($delivery instanceof ReminderDelivery) {
            if ($delivery->status === ReminderDeliveryStatus::Sent) {
                return ReminderDeliveryResult::Skipped;
            }

            if ($delivery->status === ReminderDeliveryStatus::Failed
                && $delivery->attempts >= ReminderDelivery::MAX_ATTEMPTS) {
                return ReminderDeliveryResult::Skipped;
            }

            if ($delivery->status === ReminderDeliveryStatus::Pending
                && $delivery->updated_at instanceof DateTimeInterface
                && $delivery->updated_at->getTimestamp() > now()->subMinutes(5)->getTimestamp()) {
                return ReminderDeliveryResult::Skipped;
            }

            $delivery->forceFill([
                'slot_key' => $slotKey,
                'kind' => $kind,
                'status' => ReminderDeliveryStatus::Pending,
                'missed_date' => $missedDate,
                'message_key' => $messageKey,
            ])->save();
        } else {
            try {
                $delivery = ReminderDelivery::query()->create([
                    'user_id' => (int) $user->getKey(),
                    'local_date' => $localDate,
                    'slot_key' => $slotKey,
                    'kind' => $kind,
                    'status' => ReminderDeliveryStatus::Pending,
                    'missed_date' => $missedDate,
                    'message_key' => $messageKey,
                    'attempts' => 0,
                ]);
            } catch (UniqueConstraintViolationException) {
                return ReminderDeliveryResult::Skipped;
            }
        }

        try {
            Notification::sendNow($user, new PracticeReminder(
                kind: $kind,
                messageKey: $messageKey,
            ));
        } catch (Throwable $exception) {
            $attempts = $delivery->attempts + 1;

            $delivery->forceFill([
                'status' => ReminderDeliveryStatus::Failed,
                'attempts' => $attempts,
                'last_error' => Str::limit($exception->getMessage(), 500),
            ])->save();

            Log::warning('Practice reminder delivery failed.', [
                'user_id' => (int) $user->getKey(),
                'local_date' => $localDate,
                'kind' => $kind->value,
                'missed_date' => $missedDate,
                'attempts' => $attempts,
                'error' => $exception->getMessage(),
            ]);

            return ReminderDeliveryResult::Failed;
        }

        $delivery->forceFill([
            'status' => ReminderDeliveryStatus::Sent,
            'attempts' => $delivery->attempts + 1,
            'sent_at' => now(),
            'last_error' => null,
        ])->save();

        return ReminderDeliveryResult::Sent;
    }
}
