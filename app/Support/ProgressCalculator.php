<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Works out progress totals, practice days and the current streak from the
 * sessions it is given.
 *
 * Totals come from finished sessions. A practice day is the learner-local day
 * of any complete conversation, even in a session that is not finished yet, so
 * a topic carried across several days still counts each day it was practised.
 *
 * It takes the list it is given, so the same rules answer "what does progress
 * show now?" and "what would it show after deleting these sessions?" without
 * changing anything.
 */
final readonly class ProgressCalculator
{
    /**
     * @param  list<ProgressEntry>  $entries
     */
    public function calculate(
        array $entries,
        string $timezone,
        ?CarbonImmutable $now = null,
    ): ProgressNumbers {
        $now ??= CarbonImmutable::now($timezone);

        $words = 0;
        $phrases = 0;
        $mistakes = 0;
        $grammarNotes = 0;
        $sessions = 0;

        /** @var list<string> $practiceDays */
        $practiceDays = [];

        foreach ($entries as $entry) {
            if ($entry->finished) {
                $words += $entry->words;
                $phrases += $entry->phrases;
                $mistakes += $entry->mistakes;
                $grammarNotes += $entry->grammarNotes;
                $sessions += 1;
            }

            foreach ($entry->practiceMoments as $moment) {
                // Practice happens on the learner's calendar day, not the server's.
                $practiceDays[] = $moment->setTimezone($timezone)->format('Y-m-d');
            }
        }

        return $this->fromAggregated(
            words: $words,
            phrases: $phrases,
            mistakes: $mistakes,
            grammarNotes: $grammarNotes,
            practiceDays: $practiceDays,
            sessions: $sessions,
            timezone: $timezone,
            now: $now,
        );
    }

    /**
     * The same numbers from database-grouped totals and distinct practice days.
     * Keeping this rule here means a SQL read and the entry-based tests ask one
     * authority about days, streaks and what a finished session contributes.
     *
     * @param  list<string>  $practiceDays
     */
    public function fromAggregated(
        int $words,
        int $phrases,
        int $mistakes,
        int $grammarNotes,
        array $practiceDays,
        int $sessions,
        string $timezone,
        ?CarbonImmutable $now = null,
    ): ProgressNumbers {
        $now ??= CarbonImmutable::now($timezone);

        /** @var array<string, true> $days */
        $days = [];

        foreach ($practiceDays as $day) {
            $days[$day] = true;
        }

        return new ProgressNumbers(
            words: $words,
            phrases: $phrases,
            mistakes: $mistakes,
            grammarNotes: $grammarNotes,
            practiceDays: count($days),
            currentStreak: $this->currentStreak($days, $now, $timezone),
            longestStreak: $this->longestStreak($days),
            sessions: $sessions,
        );
    }

    /**
     * The longest run of consecutive practice days anywhere in the history,
     * so the page can celebrate a past streak even after it has ended.
     *
     * @param  array<string, true>  $practiceDays
     */
    private function longestStreak(array $practiceDays): int
    {
        if ($practiceDays === []) {
            return 0;
        }

        $days = array_keys($practiceDays);
        sort($days);

        $longest = 1;
        $run = 1;
        $previous = $days[0];

        foreach (array_slice($days, 1) as $day) {
            $run = $this->previousDay($day) === $previous ? $run + 1 : 1;
            $longest = max($longest, $run);
            $previous = $day;
        }

        return $longest;
    }

    /**
     * The run of consecutive days ending today, or ending yesterday when the
     * learner has not practised today yet. A run that ended earlier is over.
     *
     * @param  array<string, true>  $practiceDays
     */
    private function currentStreak(
        array $practiceDays,
        CarbonImmutable $now,
        string $timezone,
    ): int {
        if ($practiceDays === []) {
            return 0;
        }

        $anchor = $now->setTimezone($timezone)->format('Y-m-d');

        if (! isset($practiceDays[$anchor])) {
            $anchor = $this->previousDay($anchor);

            if (! isset($practiceDays[$anchor])) {
                return 0;
            }
        }

        $streak = 0;

        while (isset($practiceDays[$anchor])) {
            $streak += 1;
            $anchor = $this->previousDay($anchor);
        }

        return $streak;
    }

    /**
     * The calendar day before a `Y-m-d` key. Calendar arithmetic runs in UTC so
     * a daylight-saving change can never skip or repeat a day.
     */
    private function previousDay(string $day): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $day, 'UTC')
            ->subDay()
            ->format('Y-m-d');
    }
}
