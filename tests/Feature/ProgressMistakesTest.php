<?php

declare(strict_types=1);

use App\Enums\FeedbackType;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use Illuminate\Support\Carbon;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * A session at the given moment. It holds no question yet, so a test can add
 * exactly the mistakes and content it needs.
 */
function progressChartSession(
    string $sessionAt,
    bool $finished = true,
    bool $archived = false,
): PracticeSession {
    $factory = match (true) {
        $archived => PracticeSession::factory()->archived(),
        $finished => PracticeSession::factory()->finished(),
        default => PracticeSession::factory(),
    };

    return $factory->create([
        'created_at' => Carbon::parse($sessionAt),
        'finished_at' => $finished ? Carbon::parse($sessionAt) : null,
        'updated_at' => Carbon::parse($sessionAt),
    ]);
}

/** A question on a session, with the moment it became a complete conversation. */
function progressChartQuestion(
    PracticeSession $session,
    ?string $completedAt = null,
): PracticeQuestion {
    return PracticeQuestion::factory()->for($session)->create([
        'position' => $session->questions()->count() + 1,
        'completed_at' => $completedAt === null ? null : Carbon::parse($completedAt),
    ]);
}

/** One mistake row, identified by the pair of what was said and the correction. */
function progressChartMistake(
    PracticeQuestion $question,
    string $said,
    string $correction = '',
    string $reason = '',
): PracticeFeedbackEntry {
    return PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => FeedbackType::Mistake,
        'content_html' => '',
        'content_text' => $said,
        'correction_html' => '',
        'correction_text' => $correction,
        'reason' => $reason,
    ]);
}

/** One non-mistake entry, so a session's content totals can be predicted. */
function progressChartContent(
    PracticeQuestion $question,
    FeedbackType $type,
    string $text,
): PracticeFeedbackEntry {
    return PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => $type,
        'content_html' => '',
        'content_text' => $text,
        'correction_html' => '',
        'correction_text' => $type === FeedbackType::GrammarNote ? '' : 'meaning',
    ]);
}

/**
 * The props the Progress page received, read from the Inertia page payload.
 *
 * @return array<string, mixed>
 */
function progressChartProps(string $timezone = 'UTC'): array
{
    $page = test()
        ->get(route('progress.index', ['tz' => $timezone]))
        ->assertOk()
        ->viewData('page');

    return $page['props'];
}

/**
 * The position of one week in the chart, so a test can read that week's count.
 *
 * @param  array<string, mixed>  $mistakes
 */
function progressChartWeekIndex(array $mistakes, string $key): int
{
    foreach ($mistakes['weeks'] as $index => $week) {
        if ($week['key'] === $key) {
            return $index;
        }
    }

    return -1;
}

it('shows the most common session mistakes across the recent weeks', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $current = progressChartSession('2026-10-26 09:00:00');
    progressChartMistake(progressChartQuestion($current, '2026-10-26 09:00:00'), 'I go', 'I went');
    progressChartMistake(progressChartQuestion($current, '2026-10-26 09:00:00'), 'I go', 'I went');

    $previous = progressChartSession('2026-10-19 09:00:00');
    progressChartMistake(progressChartQuestion($previous, '2026-10-19 09:00:00'), 'I go', 'I went');

    $props = progressChartProps();
    $mistakes = $props['mistakes'];

    expect($mistakes['weeks'])->toHaveCount(6)
        ->and($mistakes['weeks'][5]['key'])->toBe('2026-10-26')
        ->and($mistakes['series'])->toHaveCount(1)
        ->and($mistakes['series'][0]['said'])->toBe('I go')
        ->and($mistakes['series'][0]['correction'])->toBe('I went')
        ->and($mistakes['series'][0]['total'])->toBe(3)
        ->and($mistakes['series'][0]['weeks'][progressChartWeekIndex($mistakes, '2026-10-19')])->toBe(1)
        ->and($mistakes['series'][0]['weeks'][progressChartWeekIndex($mistakes, '2026-10-26')])->toBe(2);
});

it('groups the same mistake in several sessions into one series', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $first = progressChartSession('2026-10-19 09:00:00');
    progressChartMistake(progressChartQuestion($first, '2026-10-19 09:00:00'), 'I have 20 years', 'I am 20 years old');

    $second = progressChartSession('2026-10-26 09:00:00');
    progressChartMistake(progressChartQuestion($second, '2026-10-26 09:00:00'), 'I have 20 years', 'I am 20 years old');

    $mistakes = progressChartProps()['mistakes'];

    expect($mistakes['series'])->toHaveCount(1)
        ->and($mistakes['series'][0]['total'])->toBe(2);
});

it('keeps the same mistake with different reasons in one group', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    $question = progressChartQuestion($session, '2026-10-26 09:00:00');
    progressChartMistake($question, 'I go', 'I went', 'Use the past tense.');
    progressChartMistake($question, 'I go', 'I went', 'The time is yesterday.');

    $mistakes = progressChartProps()['mistakes'];

    expect($mistakes['series'])->toHaveCount(1)
        ->and($mistakes['series'][0]['total'])->toBe(1);
});

it('keeps the same correction for different mistakes in separate groups', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    $question = progressChartQuestion($session, '2026-10-26 09:00:00');
    progressChartMistake($question, 'I go', 'I went');
    progressChartMistake($question, 'I seen', 'I saw');

    $mistakes = progressChartProps()['mistakes'];

    expect($mistakes['series'])->toHaveCount(2);
});

it('counts a repeated row in the same box of the same question once', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    $question = progressChartQuestion($session, '2026-10-26 09:00:00');
    progressChartMistake($question, 'I go', 'I went');
    progressChartMistake($question, 'I go', 'I went');

    $mistakes = progressChartProps()['mistakes'];
    $index = progressChartWeekIndex($mistakes, '2026-10-26');

    expect($mistakes['series'][0]['total'])->toBe(1)
        ->and($mistakes['series'][0]['weeks'][$index])->toBe(1);
});

it('includes archived finished sessions and excludes unfinished ones', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $archived = progressChartSession('2026-10-26 09:00:00', archived: true);
    progressChartMistake(progressChartQuestion($archived, '2026-10-26 09:00:00'), 'I go', 'I went');

    $unfinished = progressChartSession('2026-10-26 10:00:00', finished: false);
    progressChartMistake(progressChartQuestion($unfinished, '2026-10-26 10:00:00'), 'I seen', 'I saw');

    $mistakes = progressChartProps()['mistakes'];

    expect($mistakes['series'])->toHaveCount(1)
        ->and($mistakes['series'][0]['said'])->toBe('I go');
});

it('does not create a mistake series from notebook rows', function (): void {
    $notebook = Notebook::factory()->create();

    PracticeFeedbackEntry::factory()->create([
        'practice_question_id' => null,
        'notebook_id' => $notebook->id,
        'type' => FeedbackType::Vocabulary,
        'content_html' => '',
        'content_text' => 'bank',
        'correction_text' => 'river edge',
    ]);

    $mistakes = progressChartProps()['mistakes'];

    expect($mistakes['has_any'])->toBeFalse()
        ->and($mistakes['has_data'])->toBeFalse()
        ->and($mistakes['series'])->toBe([]);
});

it('updates the chart after a finished session is edited', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    $question = progressChartQuestion($session, '2026-10-26 09:00:00');
    $entry = progressChartMistake($question, 'I go', 'I went');

    expect(progressChartProps()['mistakes']['series'][0]['said'])->toBe('I go');

    $entry->forceFill([
        'content_text' => 'I seen',
        'correction_text' => 'I saw',
    ])->save();

    $mistakes = progressChartProps()['mistakes'];

    expect($mistakes['series'])->toHaveCount(1)
        ->and($mistakes['series'][0]['said'])->toBe('I seen')
        ->and($mistakes['series'][0]['correction'])->toBe('I saw');
});

it('leaves the chart unchanged when a finished session is archived or restored', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    progressChartMistake(progressChartQuestion($session, '2026-10-26 09:00:00'), 'I go', 'I went');

    $before = progressChartProps()['mistakes'];

    $session->forceFill(['archived_at' => Carbon::now()])->save();
    $archived = progressChartProps()['mistakes'];

    $session->forceFill(['archived_at' => null])->save();
    $restored = progressChartProps()['mistakes'];

    expect($archived['series'])->toBe($before['series'])
        ->and($restored['series'])->toBe($before['series']);
});

it('removes a finished session from the chart when it is deleted', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    progressChartMistake(progressChartQuestion($session, '2026-10-26 09:00:00'), 'I go', 'I went');

    expect(progressChartProps()['mistakes']['series'])->toHaveCount(1);

    $session->delete();

    $mistakes = progressChartProps()['mistakes'];

    expect($mistakes['series'])->toBe([])
        ->and($mistakes['has_any'])->toBeFalse();
});

it('changes nothing when an unfinished session is deleted', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $finished = progressChartSession('2026-10-26 09:00:00');
    progressChartMistake(progressChartQuestion($finished, '2026-10-26 09:00:00'), 'I go', 'I went');

    $unfinished = progressChartSession('2026-10-26 10:00:00', finished: false);
    progressChartMistake(progressChartQuestion($unfinished, '2026-10-26 10:00:00'), 'I seen', 'I saw');

    $before = progressChartProps()['mistakes'];

    $unfinished->delete();

    expect(progressChartProps()['mistakes']['series'])->toBe($before['series']);
});

it('buckets mistakes by the local week of the session date', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    // 23:30 UTC on Sunday is already Monday morning in Tokyo.
    $session = progressChartSession('2026-10-25 23:30:00');
    progressChartMistake(progressChartQuestion($session, '2026-10-25 23:30:00'), 'I go', 'I went');

    $utc = progressChartProps('UTC')['mistakes'];
    $tokyo = progressChartProps('Asia/Tokyo')['mistakes'];

    expect($utc['series'][0]['weeks'][progressChartWeekIndex($utc, '2026-10-19')])->toBe(1)
        ->and($tokyo['series'][0]['weeks'][progressChartWeekIndex($tokyo, '2026-10-26')])->toBe(1);
});

it('buckets mistakes across the spring daylight-saving change', function (): void {
    Carbon::setTestNow('2026-03-10 12:00:00');

    // 03:30 UTC on 9 March is Sunday 23:30 in New York; 04:30 UTC is Monday
    // 00:30. The DST change happened in between.
    $sunday = progressChartSession('2026-03-09 03:30:00');
    progressChartMistake(progressChartQuestion($sunday, '2026-03-09 03:30:00'), 'I go', 'I went');

    $monday = progressChartSession('2026-03-09 04:30:00');
    progressChartMistake(progressChartQuestion($monday, '2026-03-09 04:30:00'), 'I seen', 'I saw');

    $mistakes = progressChartProps('America/New_York')['mistakes'];

    $sundayIndex = progressChartWeekIndex($mistakes, '2026-03-02');
    $mondayIndex = progressChartWeekIndex($mistakes, '2026-03-09');

    $series = collect($mistakes['series'])->keyBy('said');

    expect($sundayIndex)->toBeGreaterThanOrEqual(0)
        ->and($mondayIndex)->toBeGreaterThanOrEqual(0)
        ->and($series['I go']['weeks'][$sundayIndex])->toBe(1)
        ->and($series['I go']['weeks'][$mondayIndex])->toBe(0)
        ->and($series['I seen']['weeks'][$sundayIndex])->toBe(0)
        ->and($series['I seen']['weeks'][$mondayIndex])->toBe(1);
});

it('shows an honest empty chart when there are no mistakes', function (): void {
    $mistakes = progressChartProps()['mistakes'];

    expect($mistakes['has_any'])->toBeFalse()
        ->and($mistakes['has_data'])->toBeFalse()
        ->and($mistakes['has_trend'])->toBeFalse()
        ->and($mistakes['series'])->toBe([]);
});

it('says a trend needs more weeks when only one week has mistakes', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    progressChartMistake(progressChartQuestion($session, '2026-10-26 09:00:00'), 'I go', 'I went');

    $mistakes = progressChartProps()['mistakes'];

    expect($mistakes['has_any'])->toBeTrue()
        ->and($mistakes['has_data'])->toBeTrue()
        ->and($mistakes['has_trend'])->toBeFalse();
});

it('summarises the current week when it has a finished session', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    progressChartQuestion($session, '2026-10-26 09:00:00');

    $summary = progressChartProps()['weekly_summary'];

    expect($summary['week']['key'])->toBe('2026-10-26')
        ->and($summary['week']['is_current'])->toBeTrue()
        ->and($summary['sessions'])->toBe(1);
});

it('falls back to the most recent week with a finished session', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-12 09:00:00');
    progressChartQuestion($session, '2026-10-12 09:00:00');

    $summary = progressChartProps()['weekly_summary'];

    expect($summary['week']['key'])->toBe('2026-10-12')
        ->and($summary['week']['is_current'])->toBeFalse()
        ->and($summary['sessions'])->toBe(1);
});

it('counts archived sessions in the weekly summary', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $archived = progressChartSession('2026-10-26 09:00:00', archived: true);
    progressChartQuestion($archived, '2026-10-26 09:00:00');

    $summary = progressChartProps()['weekly_summary'];

    expect($summary['sessions'])->toBe(1);
});

it('reports the content collected in the summary week', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    $question = progressChartQuestion($session, '2026-10-26 09:00:00');
    progressChartContent($question, FeedbackType::Vocabulary, 'soup');
    progressChartContent($question, FeedbackType::Phrase, 'Could I have');
    progressChartContent($question, FeedbackType::GrammarNote, 'Use the past tense.');

    $summary = progressChartProps()['weekly_summary'];

    expect($summary['sessions'])->toBe(1)
        ->and($summary['words'])->toBe(1)
        ->and($summary['phrases'])->toBe(1)
        ->and($summary['grammar_notes'])->toBe(1);
});

it('uses the session date for the weekly summary and the completion date for practice days', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-05 09:00:00');
    $question = progressChartQuestion($session, '2026-10-26 09:00:00');
    progressChartContent($question, FeedbackType::Vocabulary, 'soup');

    $props = progressChartProps();

    expect($props['weekly_summary']['week']['key'])->toBe('2026-10-05')
        ->and($props['weekly_summary']['words'])->toBe(1)
        ->and($props['progress']['practice_days'])->toBe(1)
        ->and($props['progress']['current_streak'])->toBe(1);
});

it('does not compare mistakes when the previous week has none', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    progressChartMistake(progressChartQuestion($session, '2026-10-26 09:00:00'), 'I go', 'I went');

    $summary = progressChartProps()['weekly_summary'];

    expect($summary['mistake_appearances'])->toBe(1)
        ->and($summary['previous_mistake_appearances'])->toBeNull();
});

it('celebrates fewer weekly mistake appearances before other highlights', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $previous = progressChartSession('2026-10-19 09:00:00');
    progressChartMistake(progressChartQuestion($previous, '2026-10-19 09:00:00'), 'I go', 'I went');
    progressChartMistake(progressChartQuestion($previous, '2026-10-19 09:00:00'), 'I go', 'I went');

    $current = progressChartSession('2026-10-26 09:00:00');
    progressChartMistake(progressChartQuestion($current, '2026-10-26 09:00:00'), 'I go', 'I went');
    progressChartQuestion($current, '2026-10-25 09:00:00');

    $props = progressChartProps();

    expect($props['weekly_summary']['previous_mistake_appearances'])->toBe(2)
        ->and($props['weekly_summary']['mistake_appearances'])->toBe(1)
        ->and($props['highlight']['kind'])->toBe('weekly_mistakes_down')
        ->and($props['highlight']['previous'])->toBe(2)
        ->and($props['highlight']['current'])->toBe(1);
});

it('compares the whole week total, not one recurring mistake, for the highlight', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $previous = progressChartSession('2026-10-19 09:00:00');
    progressChartMistake(progressChartQuestion($previous, '2026-10-19 09:00:00'), 'I go', 'I went');
    progressChartMistake(progressChartQuestion($previous, '2026-10-19 09:00:00'), 'I does', 'I do');
    progressChartMistake(progressChartQuestion($previous, '2026-10-19 09:00:00'), 'I does', 'I do');
    progressChartMistake(progressChartQuestion($previous, '2026-10-19 09:00:00'), 'I does', 'I do');

    $current = progressChartSession('2026-10-26 09:00:00');
    progressChartMistake(progressChartQuestion($current, '2026-10-26 09:00:00'), 'I go', 'I went');
    progressChartMistake(progressChartQuestion($current, '2026-10-26 09:00:00'), 'I go', 'I went');

    $props = progressChartProps();

    expect($props['weekly_summary']['previous_mistake_appearances'])->toBe(4)
        ->and($props['weekly_summary']['mistake_appearances'])->toBe(2)
        ->and($props['highlight'])->toBe([
            'kind' => 'weekly_mistakes_down',
            'previous' => 4,
            'current' => 2,
        ]);
});

it('celebrates the longest streak when there is no easing', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $first = progressChartSession('2026-10-25 09:00:00');
    progressChartQuestion($first, '2026-10-25 09:00:00');

    $second = progressChartSession('2026-10-26 09:00:00');
    progressChartQuestion($second, '2026-10-26 09:00:00');

    $props = progressChartProps();

    expect($props['highlight'])->toBe([
        'kind' => 'longest_streak',
        'days' => 2,
    ]);
});

it('celebrates a busiest week when no streak or easing exists', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $first = progressChartSession('2026-10-13 09:00:00');
    progressChartQuestion($first, '2026-10-13 09:00:00');

    $second = progressChartSession('2026-10-13 10:00:00');
    progressChartQuestion($second, '2026-10-13 10:00:00');

    $current = progressChartSession('2026-10-26 09:00:00');
    progressChartQuestion($current, '2026-10-26 09:00:00');

    $props = progressChartProps();

    expect($props['progress']['longest_streak'])->toBe(1)
        ->and($props['highlight']['kind'])->toBe('busiest_week')
        ->and($props['highlight']['sessions'])->toBe(2)
        ->and($props['highlight']['week']['key'])->toBe('2026-10-12');
});

it('shows no highlight when the data cannot support one', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $session = progressChartSession('2026-10-26 09:00:00');
    progressChartQuestion($session, '2026-10-26 09:00:00');

    expect(progressChartProps()['highlight'])->toBeNull();
});
