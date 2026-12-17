<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Setting;
use App\Support\CurrentLearner;
use App\Support\LearnerTimezone;
use App\Support\ReminderPreference;

/**
 * The learner's current reminder choice.
 *
 * This is a read only: missing or unreadable values are reported as the safe
 * defaults (off, 08:00, every day) rather than written back.
 */
final readonly class ReminderPreferenceStatus
{
    /**
     * @return array{enabled: bool, time: string, days: list<int>, timezone: string}
     */
    public function current(): array
    {
        $learnerId = CurrentLearner::id();

        $values = $learnerId === null
            ? collect()
            : Setting::query()
                ->ownedBy($learnerId)
                ->whereIn('key', [
                    ReminderPreference::ENABLED_KEY,
                    ReminderPreference::TIME_KEY,
                    ReminderPreference::DAYS_KEY,
                    ReminderPreference::TIMEZONE_KEY,
                ])
                ->pluck('value', 'key');

        $days = $values->get(ReminderPreference::DAYS_KEY);

        return [
            'enabled' => $values->get(ReminderPreference::ENABLED_KEY) === '1',
            'time' => ReminderPreference::validTime($values->get(ReminderPreference::TIME_KEY))
                ?? ReminderPreference::DEFAULT_TIME,
            'days' => ReminderPreference::decodeDays(is_string($days) ? $days : null),
            'timezone' => LearnerTimezone::normalise($values->get(ReminderPreference::TIMEZONE_KEY)),
        ];
    }
}
