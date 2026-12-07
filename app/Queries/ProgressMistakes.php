<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\FeedbackType;
use App\Models\PracticeSession;
use App\Support\CurrentLearner;
use App\Support\LearnerWeek;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The learner's most common session mistakes, counted week by week.
 *
 * A mistake keeps the identity and appearance rules Collections already uses:
 * the pair of what was said and the correction, with a repeated row in the
 * same box of the same question counting once. Appearances are placed in the
 * learner's local week of the session date, and only finished sessions count,
 * archived or not. Notebooks contribute nothing.
 *
 * The work stays in the database and is bounded by the weeks being read, so a
 * large history never loads every entry into the page.
 *
 * @phpstan-type MistakeWeek array{key: string, label: string, short_label: string}
 * @phpstan-type MistakeSeries array{key: string, said: string, correction: string, total: int, weeks: list<int>}
 */
final readonly class ProgressMistakes
{
    /** How many mistake series the chart shows. */
    public const int SERIES_LIMIT = 5;

    /**
     * @param  list<LearnerWeek>  $weeks  unique weeks to read, in any order
     * @param  list<string>  $chartKeys  the chart weeks, oldest first
     * @return array{
     *     weeks: list<MistakeWeek>,
     *     series: list<MistakeSeries>,
     *     weekly_totals: array<string, int>,
     *     has_any: bool,
     *     has_data: bool,
     *     has_trend: bool
     * }
     */
    public function read(
        array $weeks,
        array $chartKeys,
        int $limit = self::SERIES_LIMIT,
    ): array {
        $weeks = $this->sortedWeeks($weeks);
        $chartKeys = array_values(array_filter(
            $chartKeys,
            fn (string $key): bool => $key !== '',
        ));

        if ($weeks === []) {
            return $this->emptyResult();
        }

        $chartIndexes = [];

        foreach ($weeks as $index => $week) {
            if (in_array($week->key, $chartKeys, true)) {
                $chartIndexes[] = $index;
            }
        }

        $top = $this->topGroups($weeks, $chartIndexes, $limit);
        $topKeys = array_values($top
            ->pluck('group_key')
            ->map(fn (mixed $key): string => (string) $key)
            ->all());

        $weeklyTotals = $this->weeklyTotals($weeks);
        $series = $this->series($weeks, $chartIndexes, $top, $topKeys);

        $chartWeeks = array_values(array_filter(
            $weeks,
            fn (LearnerWeek $week): bool => in_array($week->key, $chartKeys, true),
        ));

        $weeksPayload = array_map(
            fn (LearnerWeek $week): array => [
                'key' => $week->key,
                'label' => $week->label,
                'short_label' => $week->shortLabel,
            ],
            $chartWeeks,
        );

        $weeksWithData = 0;

        foreach ($chartWeeks as $week) {
            if (($weeklyTotals[$week->key] ?? 0) > 0) {
                $weeksWithData += 1;
            }
        }

        return [
            'weeks' => $weeksPayload,
            'series' => $series,
            'weekly_totals' => $weeklyTotals,
            'has_any' => $this->hasAny(),
            'has_data' => $weeksWithData > 0,
            'has_trend' => $weeksWithData > 1,
        ];
    }

    /**
     * @param  list<LearnerWeek>  $weeks
     * @return list<LearnerWeek>
     */
    private function sortedWeeks(array $weeks): array
    {
        $byKey = [];

        foreach ($weeks as $week) {
            $byKey[$week->key] = $week;
        }

        ksort($byKey);

        return array_values($byKey);
    }

    /**
     * The groups with the most appearances across the chart weeks. Ties follow
     * Collections' "most seen" order: the newest appearance first, then the
     * stable key.
     *
     * @param  list<LearnerWeek>  $weeks
     * @param  list<int>  $chartIndexes
     * @return Collection<int, stdClass>
     */
    private function topGroups(array $weeks, array $chartIndexes, int $limit): Collection
    {
        if ($chartIndexes === []) {
            return collect();
        }

        return DB::query()
            ->fromSub($this->perGroupWeek($weeks), 'g')
            ->whereIn('g.week_index', $chartIndexes)
            ->select('g.group_key')
            ->selectRaw('SUM(g.appearances) as total')
            ->selectRaw('MAX(g.latest_at) as latest_at')
            ->groupBy('g.group_key')
            ->orderByDesc('total')
            ->orderByDesc('latest_at')
            ->orderBy('g.group_key')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  list<LearnerWeek>  $weeks
     * @param  list<int>  $chartIndexes
     * @param  Collection<int, stdClass>  $top
     * @param  list<string>  $topKeys
     * @return list<MistakeSeries>
     */
    private function series(
        array $weeks,
        array $chartIndexes,
        Collection $top,
        array $topKeys,
    ): array {
        if ($topKeys === [] || $chartIndexes === []) {
            return [];
        }

        $rows = DB::query()
            ->fromSub($this->perGroupWeek($weeks), 'g')
            ->whereIn('g.group_key', $topKeys)
            ->whereIn('g.week_index', $chartIndexes)
            ->select(['g.group_key', 'g.week_index', 'g.appearances'])
            ->get();

        /** @var array<string, list<int>> $matrix */
        $matrix = [];

        foreach ($topKeys as $key) {
            $matrix[$key] = array_fill(0, count($chartIndexes), 0);
        }

        foreach ($rows as $row) {
            $position = array_search((int) $row->week_index, $chartIndexes, true);

            if ($position === false) {
                continue;
            }

            $key = (string) $row->group_key;
            $matrix[$key][$position] = (int) $row->appearances;
        }

        $labels = $this->labels($topKeys);
        $series = [];

        foreach ($top as $row) {
            $key = (string) $row->group_key;
            $said = '';
            $correction = '';

            if (isset($labels[$key])) {
                $said = (string) $labels[$key]->content_text;
                $correction = (string) $labels[$key]->correction_text;
            }

            $series[] = [
                'key' => $key,
                'said' => $said,
                'correction' => $correction,
                'total' => (int) $row->total,
                'weeks' => array_values(
                    $matrix[$key] ?? array_fill(0, count($chartIndexes), 0),
                ),
            ];
        }

        return $series;
    }

    /**
     * The newest row of each top group, so the chart can show what was said
     * and the correction. Bounded to the top keys rather than the collection.
     *
     * @param  list<string>  $topKeys
     * @return array<string, stdClass>
     */
    private function labels(array $topKeys): array
    {
        $ranked = $this->mistakeRows()
            ->whereIn('e.collection_key', $topKeys)
            ->select(['e.collection_key', 'e.content_text', 'e.correction_text'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY e.collection_key ORDER BY s.session_date DESC, e.id DESC) as row_number');

        $labels = [];

        foreach (DB::query()
            ->fromSub($ranked, 'r')
            ->where('r.row_number', 1)
            ->get() as $row) {
            $labels[(string) $row->collection_key] = $row;
        }

        return $labels;
    }

    /**
     * @param  list<LearnerWeek>  $weeks
     * @return array<string, int>
     */
    private function weeklyTotals(array $weeks): array
    {
        $rows = DB::query()
            ->fromSub($this->perGroupWeek($weeks), 'g')
            ->select('g.week_index')
            ->selectRaw('SUM(g.appearances) as appearances')
            ->groupBy('g.week_index')
            ->get();

        $totals = [];

        foreach ($rows as $row) {
            $week = $weeks[(int) $row->week_index] ?? null;

            if ($week instanceof LearnerWeek) {
                $totals[$week->key] = (int) $row->appearances;
            }
        }

        return $totals;
    }

    /**
     * Whether any session mistake exists at all, so the empty state can tell
     * "none yet" apart from "none in these weeks".
     */
    private function hasAny(): bool
    {
        return $this->mistakeRows()->exists();
    }

    /**
     * One row per mistake group and week, with a repeated row in the same
     * question counting once.
     *
     * @param  list<LearnerWeek>  $weeks
     */
    private function perGroupWeek(array $weeks): Builder
    {
        return DB::query()
            ->fromSub($this->windowedRows($weeks), 'a')
            ->whereNotNull('a.week_index')
            ->select(['a.group_key', 'a.week_index'])
            ->selectRaw('COUNT(DISTINCT a.practice_question_id) as appearances')
            ->selectRaw('MAX(a.session_at) as latest_at')
            ->groupBy('a.group_key', 'a.week_index');
    }

    /**
     * The mistake rows of the requested weeks, each with the week it belongs
     * to. Boundaries are parameterised instants, so midnight and daylight
     * saving are decided once by `LearnerWeek`.
     *
     * @param  list<LearnerWeek>  $weeks
     */
    private function windowedRows(array $weeks): Builder
    {
        $case = 'CASE';
        $bindings = [];

        foreach ($weeks as $index => $week) {
            $case .= ' WHEN s.session_date >= ? AND s.session_date < ? THEN ?';
            $bindings[] = $week->start->format('Y-m-d H:i:s');
            $bindings[] = $week->end->format('Y-m-d H:i:s');
            $bindings[] = $index;
        }

        $case .= ' ELSE NULL END';

        $oldest = $weeks[0];
        $newest = $weeks[count($weeks) - 1];

        return $this->mistakeRows()
            ->where('s.session_date', '>=', $oldest->start->format('Y-m-d H:i:s'))
            ->where('s.session_date', '<', $newest->end->format('Y-m-d H:i:s'))
            ->select([
                'e.collection_key as group_key',
                'e.practice_question_id',
                's.session_date as session_at',
            ])
            ->selectRaw("{$case} as week_index", $bindings);
    }

    /** The shared session-mistake rows, before any week is chosen. */
    private function mistakeRows(): Builder
    {
        return DB::table('practice_feedback_entries as e')
            ->join('practice_questions as q', 'q.id', '=', 'e.practice_question_id')
            ->join('practice_sessions as s', 's.id', '=', 'q.practice_session_id')
            ->where('s.user_id', CurrentLearner::requireId())
            ->where('e.type', FeedbackType::Mistake->value)
            ->whereNull('e.notebook_id')
            ->whereNotNull('e.collection_key')
            ->where('s.status', PracticeSession::STATUS_FINISHED)
            ->where(function (Builder $nonBlank): void {
                $nonBlank
                    ->whereRaw("TRIM(e.content_text) <> ''")
                    ->orWhereRaw("TRIM(e.correction_text) <> ''");
            });
    }

    /**
     * @return array{
     *     weeks: list<MistakeWeek>,
     *     series: list<MistakeSeries>,
     *     weekly_totals: array<string, int>,
     *     has_any: bool,
     *     has_data: bool,
     *     has_trend: bool
     * }
     */
    private function emptyResult(): array
    {
        return [
            'weeks' => [],
            'series' => [],
            'weekly_totals' => [],
            'has_any' => false,
            'has_data' => false,
            'has_trend' => false,
        ];
    }
}
