<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Weekday;

/**
 * The learner's reminder choices, stored as four plain preference rows.
 *
 * Keeping the time zone with the reminder is what lets the scheduled run know
 * the learner's local clock without a browser request. Only these keys are
 * touched, so saving a reminder can never alter study data or another
 * preference.
 */
final class ReminderPreference
{
    public const string ENABLED_KEY = 'reminders.enabled';

    public const string TIME_KEY = 'reminders.time';

    public const string DAYS_KEY = 'reminders.days';

    public const string TIMEZONE_KEY = 'reminders.timezone';

    public const string DEFAULT_TIME = '08:00';

    private function __construct() {}

    /** @return list<int> */
    public static function defaultDays(): array
    {
        return array_map(
            static fn (Weekday $weekday): int => $weekday->value,
            Weekday::cases(),
        );
    }

    /** @param  list<Weekday>  $days */
    public static function encodeDays(array $days): string
    {
        $values = array_map(
            static fn (Weekday $weekday): int => $weekday->value,
            $days,
        );

        sort($values);

        return implode(',', array_values(array_unique($values)));
    }

    /**
     * The stored weekdays, or every day when the row is missing or unreadable.
     * An explicitly empty value means the learner has no day selected.
     *
     * @return list<int>
     */
    public static function decodeDays(?string $stored): array
    {
        if ($stored === null) {
            return self::defaultDays();
        }

        if (trim($stored) === '') {
            return [];
        }

        $days = [];

        foreach (explode(',', $stored) as $part) {
            $weekday = Weekday::tryFrom((int) trim($part));

            if ($weekday instanceof Weekday) {
                $days[$weekday->value] = $weekday->value;
            }
        }

        if ($days === []) {
            return self::defaultDays();
        }

        sort($days);

        return $days;
    }

    public static function validTime(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) !== 1) {
            return null;
        }

        return $value;
    }

    /**
     * The readable reminder preference from a learner's stored key/value rows.
     *
     * @param  array<string, mixed>  $values
     * @return array{enabled: bool, time: string, days: list<int>, timezone: string}
     */
    public static function fromValues(array $values): array
    {
        $storedDays = $values[self::DAYS_KEY] ?? null;

        return [
            'enabled' => ($values[self::ENABLED_KEY] ?? null) === '1',
            'time' => self::validTime($values[self::TIME_KEY] ?? null)
                ?? self::DEFAULT_TIME,
            'days' => is_string($storedDays)
                ? self::decodeDays($storedDays)
                : self::defaultDays(),
            'timezone' => LearnerTimezone::normalise(
                $values[self::TIMEZONE_KEY] ?? null,
            ),
        ];
    }
}
