<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The learner-local day and week windows a database row can fall into.
 *
 * Boundaries are worked out in the learner's zone and then held as instants in
 * the application's zone, so the database can group stored moments without
 * guessing the server's time zone. A daylight-saving change is one shorter or
 * longer window, never a skipped or repeated calendar day.
 */
final readonly class LearnerCalendar
{
    /**
     * One window per local day from the first moment to the last, inclusive.
     *
     * @return list<array{key: string, start: CarbonImmutable, end: CarbonImmutable}>
     */
    public static function days(?string $first, ?string $last, string $timezone): array
    {
        if ($first === null || $last === null) {
            return [];
        }

        $appTimezone = (string) config('app.timezone', 'UTC');
        $start = CarbonImmutable::parse($first, $appTimezone)->setTimezone($timezone)->startOfDay();
        $end = CarbonImmutable::parse($last, $appTimezone)->setTimezone($timezone)->startOfDay();

        $windows = [];

        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $windows[] = [
                'key' => $day->format('Y-m-d'),
                'start' => $day->setTimezone($appTimezone),
                'end' => $day->addDay()->setTimezone($appTimezone),
            ];
        }

        return $windows;
    }

    /**
     * One window per Monday week from the first moment to the last, inclusive.
     *
     * @return array<string, array{key: string, start: CarbonImmutable, end: CarbonImmutable, week: LearnerWeek}>
     */
    public static function weeks(?string $first, ?string $last, string $timezone): array
    {
        if ($first === null || $last === null) {
            return [];
        }

        $appTimezone = (string) config('app.timezone', 'UTC');
        $firstWeek = LearnerWeek::of(
            CarbonImmutable::parse($first, $appTimezone)->setTimezone($timezone),
            $timezone,
        );
        $lastWeek = LearnerWeek::of(
            CarbonImmutable::parse($last, $appTimezone)->setTimezone($timezone),
            $timezone,
        );

        $weeks = [];
        $week = $firstWeek;

        while (strcmp($week->key, $lastWeek->key) <= 0) {
            $weeks[$week->key] = [
                'key' => $week->key,
                'start' => $week->start,
                'end' => $week->end,
                'week' => $week,
            ];

            $next = LearnerWeek::of(
                $week->start->setTimezone($timezone)->addWeek(),
                $timezone,
            );

            if ($next->key === $week->key) {
                break;
            }

            $week = $next;
        }

        return $weeks;
    }

    /**
     * One CASE naming the local key of a stored moment. The column is a fixed
     * column name supplied by the query, never request data.
     *
     * @param  literal-string  $column
     * @param  array<array-key, array{key: string, start: CarbonImmutable, end: CarbonImmutable}>  $windows
     * @return array{sql: literal-string, bindings: list<string>}
     */
    public static function case(string $column, array $windows): array
    {
        $sql = 'CASE';
        $bindings = [];

        foreach ($windows as $window) {
            $sql .= ' WHEN '.$column.' >= ? AND '.$column.' < ? THEN ?';
            $bindings[] = $window['start']->format('Y-m-d H:i:s');
            $bindings[] = $window['end']->format('Y-m-d H:i:s');
            $bindings[] = $window['key'];
        }

        return [
            'sql' => $sql.' ELSE NULL END',
            'bindings' => $bindings,
        ];
    }
}
