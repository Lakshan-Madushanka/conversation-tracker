<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Review;
use App\Support\CurrentLearner;
use App\Support\LearnerDay;
use App\Support\LearnerMonth;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One month of practice, day by day, for Home's Daily activity card.
 *
 * The two series answer different questions and are never added together:
 *
 * - conversations completed are the questions whose recorded completion moment
 *   falls on the day, from finished, unfinished and archived sessions alike;
 * - reviews finished are ordinary sittings that reached the finish screen and
 *   still hold a rating, from the daily suggestion, Review a bit more, Quick
 *   review and a custom sitting started from Review. Saved custom-review
 *   attempts live on their own tables and can never be read here.
 *
 * Every day of the chosen local month is returned, including quiet days, so a
 * gap is visible. Both series are grouped in the database with one CASE over
 * the month's own instant boundaries, so midnight, a month boundary and a
 * daylight-saving change are decided once by `LearnerMonth`. The number of
 * queries does not grow with the history or with the month opened.
 *
 * @phpstan-type DailyActivityDay array{
 *     key: string,
 *     day: int,
 *     weekday: string,
 *     label: string,
 *     conversations_completed: int,
 *     reviews_finished: int
 * }
 */
final readonly class HomeDailyActivity
{
    public function __construct(private LearnerDay $day) {}

    /**
     * @return array{
     *     month: array{key: string, label: string, year: int, month: int, is_current: bool},
     *     current_month: string,
     *     previous_month: string,
     *     next_month: string|null,
     *     days: list<DailyActivityDay>,
     *     totals: array{conversations_completed: int, reviews_finished: int},
     *     has_activity: bool
     * }
     */
    public function for(?Request $request = null): array
    {
        $request ??= request();

        $timezone = $this->day->timezone($request);
        $now = $this->day->now($request);
        $current = LearnerMonth::of($now, $timezone);
        $month = LearnerMonth::fromQuery($request->query('month'), $now, $timezone);
        $days = $month->days();

        $conversations = $this->conversationCounts($month, $days);
        $reviews = $this->reviewCounts($month, $days);

        $payloadDays = [];
        $totalConversations = 0;
        $totalReviews = 0;

        foreach ($days as $index => $day) {
            $conversationsToday = $conversations[$index] ?? 0;
            $reviewsToday = $reviews[$index] ?? 0;

            $totalConversations += $conversationsToday;
            $totalReviews += $reviewsToday;

            $payloadDays[] = [
                'key' => $day['key'],
                'day' => $day['day'],
                'weekday' => $day['weekday'],
                'label' => $day['label'],
                'conversations_completed' => $conversationsToday,
                'reviews_finished' => $reviewsToday,
            ];
        }

        return [
            'month' => [
                'key' => $month->key,
                'label' => $month->label,
                'year' => $month->year,
                'month' => $month->month,
                'is_current' => $month->key === $current->key,
            ],
            'current_month' => $current->key,
            'previous_month' => $month->previous()->key,
            'next_month' => $month->key === $current->key ? null : $month->next()->key,
            'days' => $payloadDays,
            'totals' => [
                'conversations_completed' => $totalConversations,
                'reviews_finished' => $totalReviews,
            ],
            'has_activity' => $totalConversations > 0 || $totalReviews > 0,
        ];
    }

    /**
     * Questions whose completion moment falls on each local day. Sessions of
     * every status count, because a complete conversation is practice even
     * before the session is finished. Notebook entries are not questions and
     * never reach this read.
     *
     * @param  list<array{key: string, day: int, weekday: string, label: string, start: CarbonImmutable, end: CarbonImmutable}>  $days
     * @return array<int, int>
     */
    private function conversationCounts(LearnerMonth $month, array $days): array
    {
        $case = $this->dayCase('completed_at', $days);

        $inner = DB::table('practice_questions')
            ->join('practice_sessions', 'practice_sessions.id', '=', 'practice_questions.practice_session_id')
            ->where('practice_sessions.user_id', CurrentLearner::requireId())
            ->whereNotNull('completed_at')
            ->where('completed_at', '>=', $month->start->format('Y-m-d H:i:s'))
            ->where('completed_at', '<', $month->end->format('Y-m-d H:i:s'))
            ->selectRaw("{$case['sql']} as day_index", $case['bindings']);

        return $this->countsByDay($inner, 'q');
    }

    /**
     * Finished ordinary sittings that still hold a rating, placed on the local
     * day the finish screen was reached. The shared `finishedWithRatings`
     * scope is the same rule Progress reports, so the two screens cannot
     * disagree. Saved custom-review attempts keep their ratings on other
     * tables and are structurally excluded.
     *
     * @param  list<array{key: string, day: int, weekday: string, label: string, start: CarbonImmutable, end: CarbonImmutable}>  $days
     * @return array<int, int>
     */
    private function reviewCounts(LearnerMonth $month, array $days): array
    {
        $case = $this->dayCase('finished_at', $days);

        $inner = Review::query()
            ->ownedBy(CurrentLearner::requireId())
            ->finishedWithRatings()
            ->where('finished_at', '>=', $month->start->format('Y-m-d H:i:s'))
            ->where('finished_at', '<', $month->end->format('Y-m-d H:i:s'))
            ->select(['reviews.id'])
            ->selectRaw("{$case['sql']} as day_index", $case['bindings'])
            ->toBase();

        return $this->countsByDay($inner, 'r');
    }

    /**
     * One row per local day that holds something. Every review has one finish
     * moment, so a plain count is one review; every question is one completed
     * conversation.
     *
     * @return array<int, int>
     */
    private function countsByDay(Builder $inner, string $alias): array
    {
        $rows = DB::query()
            ->fromSub($inner, $alias)
            ->whereNotNull('day_index')
            ->select('day_index')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('day_index')
            ->get();

        /** @var array<int, int> $counts */
        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row->day_index] = (int) $row->total;
        }

        return $counts;
    }

    /**
     * A CASE that names the local day index of a stored moment, using the
     * month's own instant boundaries. Returned SQL and bindings are applied to
     * one column, so the database groups the rows rather than the page.
     *
     * @param  literal-string  $column
     * @param  list<array{key: string, day: int, weekday: string, label: string, start: CarbonImmutable, end: CarbonImmutable}>  $days
     * @return array{sql: literal-string, bindings: list<string|int>}
     */
    private function dayCase(string $column, array $days): array
    {
        $sql = 'CASE';
        $bindings = [];

        foreach ($days as $index => $day) {
            $sql .= ' WHEN '.$column.' >= ? AND '.$column.' < ? THEN ?';
            $bindings[] = $day['start']->format('Y-m-d H:i:s');
            $bindings[] = $day['end']->format('Y-m-d H:i:s');
            $bindings[] = $index;
        }

        return [
            'sql' => $sql.' ELSE NULL END',
            'bindings' => $bindings,
        ];
    }
}
