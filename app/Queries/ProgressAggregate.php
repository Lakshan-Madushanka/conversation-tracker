<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\FeedbackType;
use App\Models\PracticeSession;
use App\Support\CurrentLearner;
use App\Support\LearnerCalendar;
use App\Support\LearnerWeek;
use App\Support\ProgressCalculator;
use App\Support\ProgressNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * The session-derived numbers and weekly content, grouped in the database.
 *
 * Content totals, completion days and week buckets are reduced by SQL, so the
 * page holds one row per day or week rather than every session, question and
 * feedback entry in the Library. The streak rules stay in ProgressCalculator:
 * this query only supplies its already-grouped inputs.
 *
 * @phpstan-type WeeklyContent array{
 *     week: LearnerWeek,
 *     sessions: int,
 *     words: int,
 *     phrases: int,
 *     grammar_notes: int
 * }
 */
final readonly class ProgressAggregate
{
    public function __construct(private ProgressCalculator $calculator) {}

    /**
     * @param  list<int>  $exceptIds
     */
    public function numbers(
        string $timezone,
        ?CarbonImmutable $now = null,
        array $exceptIds = [],
    ): ProgressNumbers {
        $facts = $this->facts($exceptIds);
        $practiceDays = $this->practiceDays(
            $facts['first_completed_at'],
            $facts['last_completed_at'],
            $timezone,
            $exceptIds,
        );

        return $this->calculator->fromAggregated(
            words: $facts['words'],
            phrases: $facts['phrases'],
            mistakes: $facts['mistakes'],
            grammarNotes: $facts['grammar_notes'],
            practiceDays: $practiceDays,
            sessions: $facts['sessions'],
            timezone: $timezone,
            now: $now,
        );
    }

    /**
     * @param  list<int>  $exceptIds
     * @return array<string, WeeklyContent>
     */
    public function weeklyContent(string $timezone, array $exceptIds = []): array
    {
        $facts = $this->facts($exceptIds);

        return $this->weeklyRows(
            $facts['first_session_at'],
            $facts['last_session_at'],
            $timezone,
            $exceptIds,
        );
    }

    /**
     * One set of facts for the numbers and the week buckets the Progress page
     * needs, so the two cannot disagree about the same session.
     *
     * @param  list<int>  $exceptIds
     * @return array{
     *     numbers: ProgressNumbers,
     *     weeks: array<string, WeeklyContent>
     * }
     */
    public function snapshot(
        string $timezone,
        ?CarbonImmutable $now = null,
        array $exceptIds = [],
    ): array {
        $facts = $this->facts($exceptIds);
        $practiceDays = $this->practiceDays(
            $facts['first_completed_at'],
            $facts['last_completed_at'],
            $timezone,
            $exceptIds,
        );
        $weeks = $this->weeklyRows(
            $facts['first_session_at'],
            $facts['last_session_at'],
            $timezone,
            $exceptIds,
        );

        return [
            'numbers' => $this->calculator->fromAggregated(
                words: $facts['words'],
                phrases: $facts['phrases'],
                mistakes: $facts['mistakes'],
                grammarNotes: $facts['grammar_notes'],
                practiceDays: $practiceDays,
                sessions: $facts['sessions'],
                timezone: $timezone,
                now: $now,
            ),
            'weeks' => $weeks,
        ];
    }

    /**
     * One row of totals plus the bounds the day and week cases need. Unfinished
     * sessions are included in the completion bounds because their complete
     * conversations still create practice days.
     *
     * @param  list<int>  $exceptIds
     * @return array{
     *     sessions: int,
     *     words: int,
     *     phrases: int,
     *     mistakes: int,
     *     grammar_notes: int,
     *     first_completed_at: string|null,
     *     last_completed_at: string|null,
     *     first_session_at: string|null,
     *     last_session_at: string|null
     * }
     */
    private function facts(array $exceptIds): array
    {
        /** @var array<string, mixed> $raw */
        $raw = (array) (DB::query()
            ->fromSub($this->sessionFacts($exceptIds), 'p')
            ->selectRaw('COALESCE(SUM(finished), 0) as sessions')
            ->selectRaw('COALESCE(SUM(words), 0) as words')
            ->selectRaw('COALESCE(SUM(phrases), 0) as phrases')
            ->selectRaw('COALESCE(SUM(mistakes), 0) as mistakes')
            ->selectRaw('COALESCE(SUM(grammar_notes), 0) as grammar_notes')
            ->selectRaw('MIN(first_completed_at) as first_completed_at')
            ->selectRaw('MAX(last_completed_at) as last_completed_at')
            ->selectRaw('MIN(session_date) as first_session_at')
            ->selectRaw('MAX(session_date) as last_session_at')
            ->first() ?? []);

        $moment = fn (string $key): ?string => isset($raw[$key])
            ? (string) $raw[$key]
            : null;

        return [
            'sessions' => (int) ($raw['sessions'] ?? 0),
            'words' => (int) ($raw['words'] ?? 0),
            'phrases' => (int) ($raw['phrases'] ?? 0),
            'mistakes' => (int) ($raw['mistakes'] ?? 0),
            'grammar_notes' => (int) ($raw['grammar_notes'] ?? 0),
            'first_completed_at' => $moment('first_completed_at'),
            'last_completed_at' => $moment('last_completed_at'),
            'first_session_at' => $moment('first_session_at'),
            'last_session_at' => $moment('last_session_at'),
        ];
    }

    /**
     * One row per session. Content belongs only to finished sessions, while
     * completion moments are kept for every session so practice days survive
     * until the session is actually deleted. Notebook entries cannot join
     * because they have no practice question.
     *
     * @param  list<int>  $exceptIds
     */
    private function sessionFacts(array $exceptIds): Builder
    {
        $counted = [
            ['words', FeedbackType::Vocabulary],
            ['phrases', FeedbackType::Phrase],
            ['mistakes', FeedbackType::Mistake],
            ['grammar_notes', FeedbackType::GrammarNote],
        ];

        $parts = [];
        $bindings = [];

        foreach ($counted as [$column, $type]) {
            $parts[] = 'SUM(CASE WHEN s.status = ? AND f.type = ? AND '.$this->nonBlankEntry($type).' THEN 1 ELSE 0 END) as '.$column;
            $bindings[] = PracticeSession::STATUS_FINISHED;
            $bindings[] = $type->value;
        }

        /** @var literal-string $sums */
        $sums = implode(', ', $parts);

        return DB::table('practice_sessions as s')
            ->leftJoin('practice_questions as q', 'q.practice_session_id', '=', 's.id')
            ->leftJoin('practice_feedback_entries as f', function (JoinClause $join): void {
                $join->on('f.practice_question_id', '=', 'q.id')
                    ->whereNull('f.notebook_id');
            })
            ->where('s.user_id', CurrentLearner::requireId())
            ->when(
                $exceptIds !== [],
                fn (Builder $query): Builder => $query->whereNotIn('s.id', $exceptIds),
            )
            ->select('s.id', 's.session_date')
            ->selectRaw('CASE WHEN s.status = ? THEN 1 ELSE 0 END as finished', [PracticeSession::STATUS_FINISHED])
            ->selectRaw('MIN(q.completed_at) as first_completed_at')
            ->selectRaw('MAX(q.completed_at) as last_completed_at')
            ->selectRaw($sums, $bindings)
            ->groupBy('s.id', 's.session_date', 's.status');
    }

    /**
     * The columns a row of this type can hold its words in, matching the blank
     * rule the editor and the session counts already use. Table rows look in
     * every stored column; rich rows look at their text and markup.
     *
     * @return literal-string
     */
    private function nonBlankEntry(FeedbackType $type): string
    {
        if ($type->isTable()) {
            $columns = [
                'content_html',
                'content_text',
                'correction_html',
                'correction_text',
                'reason',
                'example',
            ];

            $parts = array_map(
                fn (string $column): string => "TRIM(COALESCE(f.{$column}, '')) <> ''",
                $columns,
            );

            // An example saved as a list is mirrored into `example`; an empty
            // JSON list on its own holds nothing, as the model's cast says.
            $parts[] = "TRIM(COALESCE(f.example_html, '')) <> ''"
                ." AND TRIM(COALESCE(f.example_html, '')) NOT IN ('[]', 'null', '\"\"')";

            return '('.implode(' OR ', $parts).')';
        }

        return "(TRIM(COALESCE(f.content_text, '')) <> ''"
            ." OR TRIM(COALESCE(f.content_html, '')) <> '')";
    }

    /**
     * One local day per complete conversation, regardless of how many sessions
     * or questions happened on it. An unfinished session counts here too.
     *
     * @param  list<int>  $exceptIds
     * @return list<string>
     */
    private function practiceDays(
        ?string $first,
        ?string $last,
        string $timezone,
        array $exceptIds,
    ): array {
        $windows = LearnerCalendar::days($first, $last, $timezone);

        if ($windows === []) {
            return [];
        }

        $case = LearnerCalendar::case('q.completed_at', $windows);
        $inner = DB::table('practice_questions as q')
            ->join('practice_sessions as s', 's.id', '=', 'q.practice_session_id')
            ->where('s.user_id', CurrentLearner::requireId())
            ->whereNotNull('q.completed_at')
            ->when(
                $exceptIds !== [],
                fn (Builder $query): Builder => $query->whereNotIn('q.practice_session_id', $exceptIds),
            )
            ->selectRaw($case['sql'].' as practice_day', $case['bindings']);

        $rows = DB::query()
            ->fromSub($inner, 'd')
            ->whereNotNull('d.practice_day')
            ->select('d.practice_day')
            ->groupBy('d.practice_day')
            ->get();

        $days = [];

        foreach ($rows as $row) {
            $days[] = (string) $row->practice_day;
        }

        return $days;
    }

    /**
     * One row per week that holds a finished session, with the same content
     * totals the headline numbers use.
     *
     * @param  list<int>  $exceptIds
     * @return array<string, WeeklyContent>
     */
    private function weeklyRows(
        ?string $first,
        ?string $last,
        string $timezone,
        array $exceptIds,
    ): array {
        $windows = LearnerCalendar::weeks($first, $last, $timezone);

        if ($windows === []) {
            return [];
        }

        $case = LearnerCalendar::case('p.session_date', $windows);
        $keyed = DB::query()
            ->fromSub($this->sessionFacts($exceptIds), 'p')
            ->where('p.finished', 1)
            ->select('p.words', 'p.phrases', 'p.grammar_notes')
            ->selectRaw($case['sql'].' as week_key', $case['bindings']);

        $rows = DB::query()
            ->fromSub($keyed, 'w')
            ->whereNotNull('w.week_key')
            ->select('w.week_key')
            ->selectRaw('COUNT(*) as sessions')
            ->selectRaw('COALESCE(SUM(w.words), 0) as words')
            ->selectRaw('COALESCE(SUM(w.phrases), 0) as phrases')
            ->selectRaw('COALESCE(SUM(w.grammar_notes), 0) as grammar_notes')
            ->groupBy('w.week_key')
            ->get();

        $weeks = [];

        foreach ($rows as $row) {
            $key = (string) $row->week_key;

            if (! isset($windows[$key])) {
                continue;
            }

            $weeks[$key] = [
                'week' => $windows[$key]['week'],
                'sessions' => (int) $row->sessions,
                'words' => (int) $row->words,
                'phrases' => (int) $row->phrases,
                'grammar_notes' => (int) $row->grammar_notes,
            ];
        }

        return $weeks;
    }
}
