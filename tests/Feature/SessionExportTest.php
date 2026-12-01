<?php

declare(strict_types=1);

use App\Enums\FeedbackType;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Topic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    clearExportTempFiles();
});

/**
 * The workbook bytes a download handed over. A file response carries no body,
 * so the copy on disk is read instead.
 */
function exportedBytes(TestResponse $response): string
{
    return (string) file_get_contents($response->getFile()->getPathname());
}

/**
 * Every saved row of every sheet of the workbook a download returned, so a
 * test reads what the learner would see when they open the file.
 *
 * @return array<string, list<array<int, mixed>>>
 */
function exportedSheets(TestResponse $response): array
{
    $path = tempnam(sys_get_temp_dir(), 'export-').'.xlsx';
    file_put_contents($path, exportedBytes($response));

    $reader = new Reader;
    $reader->open($path);

    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];

        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }

        $sheets[$sheet->getName()] = $rows;
    }

    $reader->close();
    unlink($path);

    return $sheets;
}

/**
 * The Feedback sheet with its header row removed: one row per saved entry.
 *
 * @return list<array<int, mixed>>
 */
function exportedFeedbackRows(TestResponse $response): array
{
    return array_slice(exportedSheets($response)['Feedback'], 1);
}

/**
 * The Sessions sheet with its header row removed.
 *
 * @return list<array<int, mixed>>
 */
function exportedSessionRows(TestResponse $response): array
{
    return array_slice(exportedSheets($response)['Sessions'], 1);
}

/**
 * @return array<string, string>
 */
function exportedInfoValues(TestResponse $response): array
{
    $info = [];

    foreach (array_slice(exportedSheets($response)['Export info'], 1) as $row) {
        $info[(string) $row[0]] = (string) $row[1];
    }

    return $info;
}

function clearExportTempFiles(): void
{
    foreach (glob(storage_path('framework/tmp/exports/*.xlsx')) ?: [] as $file) {
        unlink($file);
    }
}

/**
 * One question of a session, holding the boxes the learner filled in.
 *
 * @param  array<string, mixed>  $attributes
 */
function exportQuestion(PracticeSession $session, int $position, array $attributes = []): PracticeQuestion
{
    return PracticeQuestion::factory()->for($session)->create([
        'position' => $position,
        ...$attributes,
    ]);
}

/**
 * One row of one feedback box.
 *
 * @param  array<string, mixed>  $attributes
 */
function exportEntry(PracticeQuestion $question, FeedbackType $type, array $attributes = []): PracticeFeedbackEntry
{
    return PracticeFeedbackEntry::factory()->for($question, 'practiceQuestion')->create([
        'type' => $type,
        ...$attributes,
    ]);
}

it('opens the export panel without an invented backup date', function (): void {
    $this->get(route('settings.export'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/Export')
            ->where('last_backup_at', null)
            // The download is posted by the browser, so the screen needs the
            // session's own token to send with it.
            ->where('csrf_token', fn (mixed $token): bool => is_string($token) && $token !== ''));
});

it('downloads a real spreadsheet file named for the day it was made', function (): void {
    CarbonImmutable::setTestNow('2026-12-01 09:00:00');

    $session = PracticeSession::factory()->finished()->create(['session_date' => '2026-11-20 10:00:00']);
    exportQuestion($session, 1);

    $response = $this->post(route('settings.export.download'))->assertOk();

    expect($response->headers->get('Content-Type'))
        ->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->and($response->headers->get('Content-Disposition'))
        ->toContain('spoken-english-sessions-2026-12-01.xlsx')
        ->and(str_starts_with(exportedBytes($response), 'PK'.chr(3).chr(4)))
        ->toBeTrue();
});

it('writes an export info sheet that names what the file covers', function (): void {
    $session = PracticeSession::factory()->finished()->create();
    exportQuestion($session, 1);
    exportQuestion($session, 2);

    $response = $this->post(route('settings.export.download'));

    expect(array_keys(exportedSheets($response)))->toBe(['Export info', 'Sessions', 'Feedback'])
        ->and(exportedInfoValues($response)['Includes'])
        ->toBe('Sessions: topics, dates, statuses, questions, answers and overall feedback. Feedback: every saved mistake, word, phrase, grammar note and natural version, one per row.')
        ->and(exportedInfoValues($response)['Not included'])
        ->toBe('Notebooks and their study state, review history and custom reviews.')
        ->and(exportedInfoValues($response)['Sessions'])->toBe('1')
        ->and(exportedInfoValues($response)['Questions'])->toBe('2');
});

it('exports finished, unfinished and archived sessions with their topic, date and status', function (): void {
    CarbonImmutable::setTestNow('2026-12-01 09:00:00');

    $finished = PracticeSession::factory()->finished()->create([
        'topic_id' => Topic::factory()->create(['name' => 'Job interview']),
        'session_date' => '2026-11-28 09:00:00',
    ]);
    exportQuestion($finished, 1);

    $unfinished = PracticeSession::factory()->create([
        'topic_id' => Topic::factory()->create(['name' => 'Travel']),
        'session_date' => '2026-11-29 09:00:00',
    ]);
    exportQuestion($unfinished, 1);

    $archived = PracticeSession::factory()->archived()->create([
        'topic_id' => Topic::factory()->create(['name' => 'Daily routine']),
        'session_date' => '2026-11-30 09:00:00',
    ]);
    exportQuestion($archived, 1);

    $rows = exportedSessionRows($this->post(route('settings.export.download')));

    expect($rows)->toHaveCount(3)
        ->and($rows[0][1])->toBe('Job interview')
        ->and($rows[0][2])->toBe('Finished')
        ->and($rows[0][3])->toBe('No')
        ->and($rows[1][1])->toBe('Travel')
        ->and($rows[1][2])->toBe('Unfinished')
        ->and($rows[1][3])->toBe('No')
        ->and($rows[2][1])->toBe('Daily routine')
        ->and($rows[2][2])->toBe('Finished')
        ->and($rows[2][3])->toBe('Yes')
        ->and($rows[0][0] instanceof DateTimeInterface)->toBeTrue()
        ->and($rows[0][0]->format('Y-m-d'))->toBe('2026-11-28');
});

it('exports every box of a question without markup and without blank rows', function (): void {
    $session = PracticeSession::factory()->finished()->create();
    $question = exportQuestion($session, 1, [
        'question_text' => 'What did you do last weekend?',
        'question_html' => '<p>What did you do <strong>last weekend</strong>?</p>',
        'answer_text' => 'I goed to the park.',
        'answer_html' => '<p>I goed to the park.</p>',
        'feedback_text' => 'Good detail, mind the past tense.',
    ]);

    exportEntry($question, FeedbackType::NaturalVersion, [
        'content_html' => '<p>I <em>went</em> to the park.</p>',
        'content_text' => 'I went to the park.',
    ]);
    exportEntry($question, FeedbackType::Mistake, [
        'content_text' => 'I goed',
        'correction_text' => 'I went',
        'reason' => 'irregular verb',
    ]);
    exportEntry($question, FeedbackType::Mistake, [
        'content_text' => 'goed to',
        'correction_text' => 'went to',
        'reason' => '',
    ]);
    exportEntry($question, FeedbackType::Vocabulary, [
        'content_text' => 'bank',
        'correction_text' => 'river edge, raised ground beside water',
        'example' => 'We sat by the bank.',
    ]);
    exportEntry($question, FeedbackType::Vocabulary, [
        'content_text' => 'bank',
        'correction_text' => 'river edge',
    ]);
    exportEntry($question, FeedbackType::Phrase, [
        'content_text' => 'catch up',
        'correction_text' => 'talk after a long time',
    ]);
    exportEntry($question, FeedbackType::GrammarNote, [
        'content_html' => '<p>Use the <strong>past tense</strong> here.</p>',
        'content_text' => 'Use the past tense here.',
    ]);
    exportEntry($question, FeedbackType::Phrase, [
        'content_text' => '',
        'correction_text' => '',
    ]);

    $sheets = exportedSheets($this->post(route('settings.export.download')));
    $row = $sheets['Sessions'][1];
    $entries = array_slice($sheets['Feedback'], 1);

    expect($sheets['Sessions'][0])->toBe([
        'Session date', 'Topic', 'Session status', 'Archived',
        'Question number', 'Question', 'Answer', 'Overall feedback', 'Part',
    ])
        ->and($row[4])->toBe(1)
        ->and($row[5])->toBe('What did you do last weekend?')
        ->and($row[6])->toBe('I goed to the park.')
        ->and($row[7])->toBe('Good detail, mind the past tense.')
        ->and($row[8])->toBe('');

    expect($sheets['Feedback'][0])->toBe([
        'Session date', 'Topic', 'Question number', 'Kind',
        'Entry', 'Meaning or correction', 'Why', 'Example', 'Part',
    ])
        ->and($entries[0][1])->toBe($row[1])
        ->and($entries[0][2])->toBe(1)
        ->and(array_map(fn (array $entry): array => array_slice($entry, 3), $entries))->toBe([
            ['Grammar note', 'Use the past tense here.', '', '', '', ''],
            ['Mistake', 'I goed', 'I went', 'irregular verb', '', ''],
            ['Mistake', 'goed to', 'went to', '', '', ''],
            ['Natural version', 'I went to the park.', '', '', '', ''],
            ['Phrase', 'catch up', 'talk after a long time', '', '', ''],
            ['Vocabulary', 'bank', 'river edge, raised ground beside water', '', 'We sat by the bank.', ''],
            ['Vocabulary', 'bank', 'river edge', '', '', ''],
        ]);

    $text = json_encode([$row, $entries], JSON_THROW_ON_ERROR);

    expect($text)->not->toContain('<p>')->and($text)->not->toContain('<strong>');
});

it('gives every saved entry its own row so a crowded box still arrives', function (): void {
    $session = PracticeSession::factory()->finished()->create();
    $question = exportQuestion($session, 1);

    // Words the learner saved one at a time, which together are longer than a
    // single cell. They arrive as the entries they are, not as one clipped cell.
    foreach (range(1, 700) as $number) {
        exportEntry($question, FeedbackType::Vocabulary, [
            'content_text' => 'word-'.$number,
            'correction_text' => 'a meaning long enough to be worth reading',
        ]);
    }

    $response = $this->post(route('settings.export.download'))->assertOk();
    $rows = exportedFeedbackRows($response);

    expect($rows)->toHaveCount(700)
        ->and($rows[0][3])->toBe('Vocabulary')
        ->and($rows[0][4])->toBe('word-1')
        ->and($rows[0][5])->toBe('a meaning long enough to be worth reading')
        ->and($rows[699][4])->toBe('word-700');
});

it('keeps a long saved answer intact', function (): void {
    $answer = str_repeat('practice ', 3_000);

    $session = PracticeSession::factory()->finished()->create();
    exportQuestion($session, 1, [
        'answer_text' => $answer,
        'answer_html' => '<p>'.$answer.'</p>',
    ]);

    $rows = exportedSessionRows($this->post(route('settings.export.download')));

    expect($rows)->toHaveCount(1)
        ->and($rows[0][6])->toBe($answer)
        ->and($rows[0][8])->toBe('');
});

it('continues a cell a spreadsheet cannot hold instead of refusing the file', function (): void {
    $answer = str_repeat('We practised every day. ', 4_000);

    $session = PracticeSession::factory()->finished()->create();
    exportQuestion($session, 1, [
        'answer_text' => $answer,
        'answer_html' => '<p>'.$answer.'</p>',
    ]);

    $response = $this->post(route('settings.export.download'))->assertOk();
    $rows = exportedSessionRows($response);

    // The learner gets the whole answer back as continuing rows instead of a
    // refusal they could only fix by editing what they saved.
    expect($rows)->toHaveCount(3)
        ->and(implode('', array_map(fn (array $row): string => (string) $row[6], $rows)))->toBe($answer)
        ->and($rows[0][8])->toBe('')
        ->and($rows[1][8])->toBe('2 of 3')
        ->and($rows[2][8])->toBe('3 of 3')
        ->and($rows[1][4])->toBe($rows[0][4])
        ->and($rows[1][5])->toBe('')
        ->and($rows[1][7])->toBe('')
        ->and($rows[1][0]->format('Y-m-d'))->toBe($rows[0][0]->format('Y-m-d'))
        ->and($rows[1][1])->toBe($rows[0][1])
        ->and(exportedInfoValues($response)['Long text'])
        ->toBe('A cell longer than a spreadsheet can hold continues on the rows below it, marked in the Part column. Nothing is cut short.');
});

it('records the shared backup date only once the file is ready', function (): void {
    CarbonImmutable::setTestNow('2026-12-01 09:00:00');

    expect(DB::table('settings')->where('key', 'last_backup_at')->count())->toBe(0);

    $session = PracticeSession::factory()->finished()->create();
    exportQuestion($session, 1);

    $response = $this->post(route('settings.export.download'))->assertOk();

    expect($response->headers->get('Set-Cookie'))
        ->toContain('session_export_done')
        // The screen reads this marker itself, so an HttpOnly copy would leave
        // the learner waiting for a confirmation that already happened.
        ->not->toContain('HttpOnly')
        ->and(DB::table('settings')->where('key', 'last_backup_at')->value('value'))
        ->toBe('2026-12-01 09:00:00');

    $this->get(route('settings.export'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('last_backup_at', '2026-12-01T09:00:00+00:00'));
});

it('leaves no workbook behind and moves no date when the export fails partway', function (): void {
    CarbonImmutable::setTestNow('2026-12-01 09:00:00');

    $session = PracticeSession::factory()->finished()->create();
    exportQuestion($session, 1);

    // Stands in for the read giving up halfway through a long history, which is
    // the moment a half-written file could otherwise be handed over.
    $listener = 'eloquent.retrieved: '.PracticeSession::class;
    Event::listen($listener, fn (): bool => throw new RuntimeException('the read stopped'));

    try {
        $this->post(route('settings.export.download'))->assertStatus(500);
    } finally {
        Event::forget($listener);
    }

    expect(glob(storage_path('framework/tmp/exports/*.xlsx')) ?: [])->toBe([])
        ->and(DB::table('settings')->count())->toBe(0);
});
it('performs no writes to learning data while exporting', function (): void {
    $session = PracticeSession::factory()->finished()->create();
    $question = exportQuestion($session, 1);
    exportEntry($question, FeedbackType::Vocabulary, ['content_text' => 'bank', 'correction_text' => 'river edge']);

    $tables = [
        'topics', 'practice_sessions', 'practice_questions', 'practice_feedback_entries',
        'collection_item_marks', 'reviews', 'review_items', 'ratings', 'review_schedules',
        'review_suggestion_declines', 'custom_reviews', 'custom_review_items',
        'custom_review_attempts', 'custom_review_attempt_items', 'notebooks',
    ];

    $before = [];

    foreach ($tables as $table) {
        $before[$table] = DB::table($table)->get()->map(fn (object $row): string => (string) json_encode($row))->all();
    }

    $this->post(route('settings.export.download'))->assertOk();

    foreach ($tables as $table) {
        expect($before[$table])->toBe(
            DB::table($table)->get()->map(fn (object $row): string => (string) json_encode($row))->all(),
        );
    }
});

it('hands over an honest workbook when nothing is saved yet', function (): void {
    $response = $this->post(route('settings.export.download'))->assertOk();

    expect(exportedSessionRows($response))->toBe([])
        ->and(exportedFeedbackRows($response))->toBe([])
        ->and(exportedInfoValues($response)['Sessions'])->toBe('0')
        ->and(exportedInfoValues($response)['Questions'])->toBe('0');
});

it('only hands the file over through a posted request', function (): void {
    $this->get(route('settings.export.download'))->assertMethodNotAllowed();
});
