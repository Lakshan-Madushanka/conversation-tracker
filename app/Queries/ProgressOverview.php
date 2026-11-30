<?php

declare(strict_types=1);

namespace App\Queries;

use App\Support\LearnerDay;
use App\Support\LearnerWeek;
use App\Support\ProgressCalculator;
use App\Support\ProgressEntry;
use App\Support\ProgressNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Everything the Progress page reads in one pass: the session-derived numbers,
 * the recent mistake chart, the weekly summary, one honest highlight and the
 * separate review-activity totals.
 *
 * The numbers and the weekly content totals come from the same list of
 * sessions, so the page cannot show two different versions of the same week.
 * The mistake chart is a separate bounded read, placed in the learner's local
 * weeks by the session date.
 *
 * @phpstan-type WeeklyContent array{
 *     week: LearnerWeek,
 *     sessions: int,
 *     words: int,
 *     phrases: int,
 *     grammar_notes: int
 * }
 */
final readonly class ProgressOverview
{
    /** How many recent weeks the mistake chart shows. */
    public const int CHART_WEEKS = 6;

    public function __construct(
        private ProgressSessions $sessions,
        private ProgressCalculator $calculator,
        private ProgressMistakes $mistakes,
        private ProgressReviewActivity $reviewActivity,
        private LearnerDay $day,
    ) {}

    /**
     * @return array{
     *     numbers: ProgressNumbers,
     *     mistakes: array{
     *         weeks: list<array{key: string, label: string, short_label: string}>,
     *         series: list<array{key: string, said: string, correction: string, total: int, weeks: list<int>}>,
     *         weekly_totals: array<string, int>,
     *         has_any: bool,
     *         has_data: bool,
     *         has_trend: bool
     *     },
     *     weekly_summary: array{
     *         week: array{key: string, label: string, is_current: bool},
     *         sessions: int,
     *         words: int,
     *         phrases: int,
     *         grammar_notes: int,
     *         mistake_appearances: int,
     *         previous_mistake_appearances: int|null
     *     }|null,
     *     highlight: array{
     *         kind: 'weekly_mistakes_down'|'longest_streak'|'busiest_week',
     *         previous?: int,
     *         current?: int,
     *         days?: int,
     *         sessions?: int,
     *         week?: array{key: string, label: string}
     *     }|null,
     *     review_activity: array{
     *         items_practised: int,
     *         review_days: int,
     *         reviews_finished: int
     *     }
     * }
     */
    public function for(?Request $request = null): array
    {
        $request ??= request();

        $timezone = $this->day->timezone($request);
        $now = $this->day->now($request);

        $entries = $this->sessions->entries();
        $numbers = $this->calculator->calculate($entries, $timezone, $now);

        $chartWeeks = LearnerWeek::recent($now, $timezone, self::CHART_WEEKS);
        $currentKey = LearnerWeek::of($now, $timezone)->key;

        $content = $this->contentWeeks($entries, $timezone);
        $summaryWeek = $this->summaryWeek($content, $currentKey);

        $weeks = $chartWeeks;

        if ($summaryWeek instanceof LearnerWeek) {
            $weeks[] = $summaryWeek;
            $weeks[] = $summaryWeek->previous();
        }

        $mistakes = $this->mistakes->read(
            $weeks,
            array_map(
                fn (LearnerWeek $week): string => $week->key,
                $chartWeeks,
            ),
        );

        $weeklySummary = $summaryWeek instanceof LearnerWeek
            ? $this->weeklySummary(
                $summaryWeek,
                $content,
                $mistakes['weekly_totals'],
                $currentKey,
            )
            : null;

        return [
            'numbers' => $numbers,
            'mistakes' => $mistakes,
            'weekly_summary' => $weeklySummary,
            'highlight' => $this->highlight($numbers, $weeklySummary, $content),
            'review_activity' => $this->reviewActivity->read($timezone),
        ];
    }

    /**
     * Finished sessions grouped by the learner-local week of their session
     * date. Archived sessions are included because the entries already carry
     * them.
     *
     * @param  list<ProgressEntry>  $entries
     * @return array<string, WeeklyContent>
     */
    private function contentWeeks(array $entries, string $timezone): array
    {
        $weeks = [];

        foreach ($entries as $entry) {
            if (! $entry->finished || ! $entry->sessionDate instanceof CarbonImmutable) {
                continue;
            }

            $week = LearnerWeek::of($entry->sessionDate, $timezone);

            $weeks[$week->key] ??= [
                'week' => $week,
                'sessions' => 0,
                'words' => 0,
                'phrases' => 0,
                'grammar_notes' => 0,
            ];

            $weeks[$week->key]['sessions'] += 1;
            $weeks[$week->key]['words'] += $entry->words;
            $weeks[$week->key]['phrases'] += $entry->phrases;
            $weeks[$week->key]['grammar_notes'] += $entry->grammarNotes;
        }

        return $weeks;
    }

    /**
     * The current week when it holds a finished session, otherwise the most
     * recent week that does. A learner returning after a gap still sees a
     * meaningful summary.
     *
     * @param  array<string, WeeklyContent>  $content
     */
    private function summaryWeek(array $content, string $currentKey): ?LearnerWeek
    {
        if (($content[$currentKey]['sessions'] ?? 0) > 0) {
            return $content[$currentKey]['week'];
        }

        $keys = array_keys($content);
        rsort($keys);

        foreach ($keys as $key) {
            if (($content[$key]['sessions'] ?? 0) > 0) {
                return $content[$key]['week'];
            }
        }

        return null;
    }

    /**
     * @param  array<string, WeeklyContent>  $content
     * @param  array<string, int>  $weeklyTotals
     * @return array{
     *     week: array{key: string, label: string, is_current: bool},
     *     sessions: int,
     *     words: int,
     *     phrases: int,
     *     grammar_notes: int,
     *     mistake_appearances: int,
     *     previous_mistake_appearances: int|null
     * }
     */
    private function weeklySummary(
        LearnerWeek $week,
        array $content,
        array $weeklyTotals,
        string $currentKey,
    ): array {
        $data = $content[$week->key] ?? [
            'sessions' => 0,
            'words' => 0,
            'phrases' => 0,
            'grammar_notes' => 0,
        ];

        $previousTotal = $weeklyTotals[$week->previous()->key] ?? 0;

        return [
            'week' => [
                'key' => $week->key,
                'label' => $week->label,
                'is_current' => $week->key === $currentKey,
            ],
            'sessions' => $data['sessions'],
            'words' => $data['words'],
            'phrases' => $data['phrases'],
            'grammar_notes' => $data['grammar_notes'],
            'mistake_appearances' => $weeklyTotals[$week->key] ?? 0,
            'previous_mistake_appearances' => $previousTotal > 0 ? $previousTotal : null,
        ];
    }

    /**
     * One genuine win, chosen in a fixed order: fewer mistake appearances
     * across the whole summary week than the week before (not one named
     * mistake), then the longest streak so far, then the busiest week. When
     * none is supported, the page shows the activity without inventing one.
     *
     * @param  array<string, WeeklyContent>  $content
     * @param  array{
     *     week: array{key: string, label: string, is_current: bool},
     *     sessions: int,
     *     words: int,
     *     phrases: int,
     *     grammar_notes: int,
     *     mistake_appearances: int,
     *     previous_mistake_appearances: int|null
     * }|null  $summary
     * @return array{
     *     kind: 'weekly_mistakes_down'|'longest_streak'|'busiest_week',
     *     previous?: int,
     *     current?: int,
     *     days?: int,
     *     sessions?: int,
     *     week?: array{key: string, label: string}
     * }|null
     */
    private function highlight(
        ProgressNumbers $numbers,
        ?array $summary,
        array $content,
    ): ?array {
        if ($summary !== null) {
            $previous = $summary['previous_mistake_appearances'];
            $current = $summary['mistake_appearances'];

            if ($previous !== null && $previous >= 2 && $current < $previous) {
                return [
                    'kind' => 'weekly_mistakes_down',
                    'previous' => $previous,
                    'current' => $current,
                ];
            }
        }

        if ($numbers->longestStreak >= 2) {
            return [
                'kind' => 'longest_streak',
                'days' => $numbers->longestStreak,
            ];
        }

        $busiest = $this->busiestWeek($content);

        if ($busiest !== null) {
            return [
                'kind' => 'busiest_week',
                'sessions' => $busiest['sessions'],
                'week' => [
                    'key' => $busiest['week']->key,
                    'label' => $busiest['week']->label,
                ],
            ];
        }

        return null;
    }

    /**
     * The one week with strictly more finished sessions than every other
     * week, when it holds at least two. A tie is not a "busiest" week.
     *
     * @param  array<string, WeeklyContent>  $content
     * @return WeeklyContent|null
     */
    private function busiestWeek(array $content): ?array
    {
        $highest = 0;
        $second = 0;
        $busiest = null;

        foreach ($content as $week) {
            if ($week['sessions'] > $highest) {
                $second = $highest;
                $highest = $week['sessions'];
                $busiest = $week;

                continue;
            }

            if ($week['sessions'] > $second) {
                $second = $week['sessions'];
            }
        }

        if ($highest < 2 || $highest <= $second || $busiest === null) {
            return null;
        }

        return $busiest;
    }
}
