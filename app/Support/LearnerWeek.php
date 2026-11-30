<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * One Monday-based week on the learner's own calendar.
 *
 * Progress groups session content and mistakes by the week the session
 * happened, not by the server's week. The boundaries are worked out in the
 * learner's time zone and then held as instants in the application's zone, so
 * a database comparison stays correct across midnight and daylight-saving
 * changes.
 */
final readonly class LearnerWeek
{
    public function __construct(
        /** The local Monday, as `Y-m-d`. */
        public string $key,
        /** The first instant of the week, in the application time zone. */
        public CarbonImmutable $start,
        /** The first instant of the next week, in the application time zone. */
        public CarbonImmutable $end,
        /** A readable label such as "19–25 October 2026". */
        public string $label,
        /** A short label for a chart column, such as "19 Oct". */
        public string $shortLabel,
        public string $timezone,
    ) {}

    /** The local week one moment falls in. */
    public static function of(CarbonImmutable $moment, string $timezone): self
    {
        $localStart = $moment
            ->setTimezone($timezone)
            ->startOfWeek(CarbonImmutable::MONDAY)
            ->startOfDay();
        $localEnd = $localStart->addWeek();
        $appTimezone = (string) config('app.timezone', 'UTC');

        return new self(
            key: $localStart->format('Y-m-d'),
            start: $localStart->setTimezone($appTimezone),
            end: $localEnd->setTimezone($appTimezone),
            label: self::labelFor($localStart, $localEnd),
            shortLabel: $localStart->format('j M'),
            timezone: $timezone,
        );
    }

    /**
     * The recent weeks ending with the current local week, oldest first.
     *
     * @return list<self>
     */
    public static function recent(
        CarbonImmutable $now,
        string $timezone,
        int $count = 6,
    ): array {
        $weeks = [self::of($now, $timezone)];

        for ($index = 1; $index < max(1, $count); $index++) {
            $weeks[] = $weeks[count($weeks) - 1]->previous();
        }

        return array_reverse($weeks);
    }

    /** The week immediately before this one on the learner's calendar. */
    public function previous(): self
    {
        // Step back in the learner's local time, so a daylight-saving change
        // never lands the previous week on the wrong Monday.
        return self::of(
            $this->start->setTimezone($this->timezone)->subWeek(),
            $this->timezone,
        );
    }

    /** Whether a moment sits inside this week. */
    public function contains(CarbonImmutable $moment): bool
    {
        return $moment->greaterThanOrEqualTo($this->start)
            && $moment->lessThan($this->end);
    }

    private static function labelFor(
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): string {
        $last = $end->subDay();

        if ($start->year !== $last->year) {
            return $start->format('j F Y').'–'.$last->format('j F Y');
        }

        if ($start->month !== $last->month) {
            return $start->format('j F').'–'.$last->format('j F Y');
        }

        return $start->format('j').'–'.$last->format('j F Y');
    }
}
