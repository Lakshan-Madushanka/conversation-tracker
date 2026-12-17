<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Enums\Weekday;
use App\Models\Setting;
use App\Support\CurrentLearner;
use App\Support\ReminderPreference;

/**
 * Remembers the learner's reminder switch, time, weekdays and time zone.
 *
 * Only the four reminder preference rows are written, so a reminder change
 * never touches another preference or any study record.
 */
final readonly class UpdateReminderPreference
{
    /**
     * @param  list<Weekday>  $days
     */
    public function handle(bool $enabled, string $time, array $days, string $timezone): void
    {
        $learnerId = CurrentLearner::requireId();

        $values = [
            ReminderPreference::ENABLED_KEY => $enabled ? '1' : '0',
            ReminderPreference::TIME_KEY => $time,
            ReminderPreference::DAYS_KEY => ReminderPreference::encodeDays($days),
            ReminderPreference::TIMEZONE_KEY => $timezone,
        ];

        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(
                ['user_id' => $learnerId, 'key' => $key],
                ['value' => $value],
            );
        }
    }
}
