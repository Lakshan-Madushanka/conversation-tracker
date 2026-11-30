<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * One calendar month on the learner's own calendar.
 *
 * Home's Daily activity card reads one month at a time. The boundaries are
 * worked out in the learner's time zone and then held as instants in the
 * application's zone, so a comparison against the stored moments stays correct
 * across midnight, a month boundary and daylight-saving changes.
 *
 * A month that cannot be read, or that lies in the future, is never shown:
 * the learner gets their current local month instead of a made-up range.
 */
final readonly class LearnerMonth
{
    /**
     * @param  string  $key  the local month as `Y-m`
     * @param  CarbonImmutable  $start  the first instant of the month, in the application time zone
     * @param  CarbonImmutable  $end  the first instant of the next month, in the application time zone
     * @param  string  $label  a readable label such as "November 2026"
     * @param  int  $year  the local year
     * @param  int  $month  the local month number, 1 to 12
     * @param  string  $timezone  the learner's time zone
     */
    public function __construct(
        public string $key,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public string $label,
        public int $year,
        public int $month,
        public string $timezone,
    ) {}

    /** The local month one moment falls in. */
    public static function of(CarbonImmutable $moment, string $timezone): self
    {
        $localStart = $moment
            ->setTimezone($timezone)
            ->startOfMonth()
            ->startOfDay();
        $localEnd = $localStart->addMonthNoOverflow();
        $appTimezone = (string) config('app.timezone', 'UTC');

        return new self(
            key: $localStart->format('Y-m'),
            start: $localStart->setTimezone($appTimezone),
            end: $localEnd->setTimezone($appTimezone),
            label: $localStart->format('F Y'),
            year: (int) $localStart->format('Y'),
            month: (int) $localStart->format('n'),
            timezone: $timezone,
        );
    }

    /**
     * The chosen month, or the learner's current month when the value cannot
     * be read or lies in the future. A month is chosen as `Y-m`.
     */
    public static function fromQuery(
        mixed $value,
        CarbonImmutable $now,
        string $timezone,
    ): self {
        $current = self::of($now, $timezone);

        if (! is_string($value) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) !== 1) {
            return $current;
        }

        try {
            $moment = CarbonImmutable::createFromFormat('!Y-m', $value, $timezone);
        } catch (Throwable) {
            return $current;
        }

        if (! $moment instanceof CarbonImmutable || $moment->format('Y-m') !== $value) {
            return $current;
        }

        $chosen = self::of($moment, $timezone);

        return $chosen->key > $current->key ? $current : $chosen;
    }

    /** The local month immediately before this one. */
    public function previous(): self
    {
        return self::of(
            $this->start->setTimezone($this->timezone)->subMonthNoOverflow(),
            $this->timezone,
        );
    }

    /** The local month immediately after this one. */
    public function next(): self
    {
        return self::of(
            $this->start->setTimezone($this->timezone)->addMonthNoOverflow(),
            $this->timezone,
        );
    }

    /**
     * Every local day of the month, with the instant boundaries a database
     * comparison needs. The first day is always the 1st and the last is the
     * last day of the month, so gaps stay visible.
     *
     * @return list<array{
     *     key: string,
     *     day: int,
     *     weekday: string,
     *     label: string,
     *     start: CarbonImmutable,
     *     end: CarbonImmutable
     * }>
     */
    public function days(): array
    {
        $appTimezone = (string) config('app.timezone', 'UTC');
        $localStart = $this->start->setTimezone($this->timezone);
        $days = [];

        for ($index = 0; $index < $localStart->daysInMonth; $index++) {
            $dayStart = $localStart->addDays($index)->startOfDay();
            $dayEnd = $dayStart->addDay();

            $days[] = [
                'key' => $dayStart->format('Y-m-d'),
                'day' => (int) $dayStart->format('j'),
                'weekday' => $dayStart->format('D'),
                'label' => $dayStart->format('D j M'),
                'start' => $dayStart->setTimezone($appTimezone),
                'end' => $dayEnd->setTimezone($appTimezone),
            ];
        }

        return $days;
    }
}
