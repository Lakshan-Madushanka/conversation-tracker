<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\ReminderDeliveryStatus;
use App\Models\ReminderDelivery;
use App\Models\User;
use App\Support\ReminderMessages;
use Carbon\CarbonImmutable;

/**
 * Whether a learner is due a gentle follow-up for a missed practice/review day.
 *
 * A missed day is the most recent weekday the learner chose for reminders
 * before today (within one week) on which they had no qualifying practice or
 * review. Its follow-up travels with the next scheduled reminder slot, so it
 * is evaluated only when today's slot itself is due and is combined with the
 * ordinary reminder into one nudge.
 *
 * The follow-up is suppressed when the learner returned after the missed day,
 * when reminders did not exist yet on that day, or when an earlier follow-up
 * has already covered the missed day. Nothing is written here.
 */
final readonly class PracticeFollowUp
{
    public function __construct(private LearnerActivity $activity) {}

    /**
     * @param  array{enabled: bool, time: string, days: list<int>, timezone: string}  $preference
     * @return array{missed_date: string, message_key: string}|null
     */
    public function for(
        User $user,
        array $preference,
        string $localDate,
        ?string $enabledSince = null,
    ): ?array {
        $timezone = $preference['timezone'];
        $today = CarbonImmutable::parse($localDate, $timezone)->startOfDay();
        $missed = $this->mostRecentEnabledDay(
            $today,
            $preference['days'],
            $preference['time'],
            $enabledSince,
            $timezone,
        );

        if (! $missed instanceof CarbonImmutable) {
            return null;
        }

        $missedDate = $missed->toDateString();
        $userId = (int) $user->getKey();

        if ($this->activity->hasQualifyingActivityOn($userId, $missedDate, $timezone)) {
            return null;
        }

        if ($this->activity->hasQualifyingActivityAfter($userId, $missedDate, $timezone)) {
            return null;
        }

        if ($this->alreadyCovered($userId, $missedDate, $localDate)) {
            return null;
        }

        return [
            'missed_date' => $missedDate,
            'message_key' => $this->nextMessageKey($userId),
        ];
    }

    /**
     * @param  list<int>  $days
     */
    private function mostRecentEnabledDay(
        CarbonImmutable $today,
        array $days,
        string $time,
        ?string $enabledSince,
        string $timezone,
    ): ?CarbonImmutable {
        $enabledAt = is_string($enabledSince) && $enabledSince !== ''
            ? CarbonImmutable::parse($enabledSince)->setTimezone($timezone)
            : null;

        $candidate = $today->subDay();

        for ($offset = 0; $offset < 7; $offset += 1) {
            if (in_array($candidate->dayOfWeekIso, $days, true)) {
                $slotAt = $candidate->setTimeFromTimeString($time);

                if ($enabledAt instanceof CarbonImmutable && $slotAt->lessThan($enabledAt)) {
                    return null;
                }

                return $candidate;
            }

            $candidate = $candidate->subDay();
        }

        return null;
    }

    /**
     * A previously delivered follow-up covers this missed day when it names
     * the same day or a later one; that keeps one combined nudge per slot even
     * across several missed days.
     */
    private function alreadyCovered(int $userId, string $missedDate, string $localDate): bool
    {
        return ReminderDelivery::query()
            ->where('user_id', $userId)
            ->whereNotNull('missed_date')
            ->where('missed_date', '>=', $missedDate)
            ->where('local_date', '<', $localDate)
            ->where('status', ReminderDeliveryStatus::Sent)
            ->exists();
    }

    private function nextMessageKey(int $userId): string
    {
        $lastKey = ReminderDelivery::query()
            ->where('user_id', $userId)
            ->where('status', ReminderDeliveryStatus::Sent)
            ->whereNotNull('message_key')
            ->orderByDesc('id')
            ->value('message_key');

        return ReminderMessages::next(is_string($lastKey) ? $lastKey : null)['key'];
    }
}
