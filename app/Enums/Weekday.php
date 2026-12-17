<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The days of the week a reminder can arrive on, numbered the ISO way.
 *
 * Stored values are the ISO weekday numbers (Monday is 1, Sunday is 7) so the
 * calendar arithmetic and the learner-facing labels never disagree.
 */
enum Weekday: int
{
    case Monday = 1;

    case Tuesday = 2;

    case Wednesday = 3;

    case Thursday = 4;

    case Friday = 5;

    case Saturday = 6;

    case Sunday = 7;

    public function shortLabel(): string
    {
        return match ($this) {
            self::Monday => 'Mon',
            self::Tuesday => 'Tue',
            self::Wednesday => 'Wed',
            self::Thursday => 'Thu',
            self::Friday => 'Fri',
            self::Saturday => 'Sat',
            self::Sunday => 'Sun',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Monday => 'Monday',
            self::Tuesday => 'Tuesday',
            self::Wednesday => 'Wednesday',
            self::Thursday => 'Thursday',
            self::Friday => 'Friday',
            self::Saturday => 'Saturday',
            self::Sunday => 'Sunday',
        };
    }
}
