<?php

declare(strict_types=1);

use App\Actions\Collections\SaveItemMark;
use App\Enums\FeedbackType;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Topic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ExportFileReader;

/**
 * The four collection exports: one category of saved item, from notebooks and
 * from sessions, with the session states the learner asked for.
 *
 * The tests follow the learner's view. An item that quietly disappeared, a word
 * that merged with the same spelling from another notebook, or a file that
 * promised more than it carried is a broken backup even when the download said
 * it succeeded.
 */
afterEach(function (): void {
    CarbonImmutable::setTestNow();
    ExportFileReader::clearTempFiles();
});

/**
 * One session with the finished/archived state the learner gave it.
 *
 * A session can be both unfinished and archived, which only the two session
 * options together should ever reach.
 */
function exportCollectionSession(string $topic, bool $finished = true, bool $archived = false): PracticeSession
{
    return PracticeSession::factory()->create([
        'topic_id' => Topic::factory()->create(['name' => $topic]),
        'session_date' => '2026-11-20 10:00:00',
        'status' => $finished ? PracticeSession::STATUS_FINISHED : PracticeSession::STATUS_UNFINISHED,
        'finished_at' => $finished ? now() : null,
        'archived_at' => $archived ? now() : null,
    ]);
}

/**
 * One saved row of a session's box.
 *
 * @param  array<string, mixed>  $attributes
 */
function exportCollectionEntry(PracticeQuestion $question, FeedbackType $type, array $attributes = []): PracticeFeedbackEntry
{
    return PracticeFeedbackEntry::factory()->for($question, 'practiceQuestion')->create(array_merge([
        'type' => $type,
        'content_text' => 'a saved thing',
        'correction_text' => '',
        'reason' => '',
        'example' => '',
        'example_html' => [],
    ], $attributes));
}

/**
 * One saved row of a notebook's box, in the order the editor stores it.
 *
 * @param  array<string, mixed>  $attributes
 */
function exportCollectionRow(
    Notebook $notebook,
    string $subject,
    FeedbackType $type = FeedbackType::Vocabulary,
    array $attributes = [],
): PracticeFeedbackEntry {
    $position = (int) $notebook->entries()->where('type', $type->value)->max('position') + 1;

    return PracticeFeedbackEntry::factory()->for($notebook)->create(array_merge([
        'practice_question_id' => null,
        'type' => $type,
        'position' => $position,
        'client_id' => (string) Str::uuid(),
        'content_text' => $subject,
        'correction_text' => '',
        'reason' => '',
        'example' => '',
        'example_html' => [],
    ], $attributes));
}

/** One collection download, posted the way the panel posts it. */
function exportCollectionDownload(
    string $scope,
    bool $includeUnfinished = false,
    bool $includeArchived = false,
): TestResponse {
    $payload = ['scope' => $scope];

    if ($includeUnfinished) {
        $payload['include_unfinished'] = '1';
    }

    if ($includeArchived) {
        $payload['include_archived'] = '1';
    }

    return test()->post(route('settings.export.download'), $payload)->assertOk();
}

/**
 * The saved words the Collection items sheet carries, in row order.
 *
 * @return list<string>
 */
function exportCollectionEntries(TestResponse $response): array
{
    return array_map(
        fn (array $row): string => (string) $row[8],
        ExportFileReader::rows($response, 'Collection items'),
    );
}

/**
 * One Collection items row, found by the Study item id it names rather than by
 * its position, so a change of column order cannot hide a wrong mark.
 *
 * @param  list<array<int, mixed>>  $rows
 * @return array<int, mixed>
 */
function exportCollectionRowById(array $rows, string $identity): array
{
    foreach ($rows as $row) {
        if ((string) $row[12] === $identity) {
            return $row;
        }
    }

    throw new RuntimeException('no Collection items row for '.$identity);
}

it('exports one collection per file, named for its kind and carrying only that kind', function (): void {
    CarbonImmutable::setTestNow('2026-12-01 09:00:00');

    $session = exportCollectionSession('Travel');
    $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);
    exportCollectionEntry($question, FeedbackType::Vocabulary, ['content_text' => 'bank', 'correction_text' => 'river edge']);
    exportCollectionEntry($question, FeedbackType::Phrase, ['content_text' => 'catch up']);
    exportCollectionEntry($question, FeedbackType::GrammarNote, ['content_text' => 'Use the past tense.']);
    exportCollectionEntry($question, FeedbackType::Mistake, ['content_text' => 'I goed', 'correction_text' => 'I went']);

    $notebook = Notebook::factory()->for(Topic::factory()->create(['name' => 'Reading']))->create(['name' => 'Nature reading']);
    exportCollectionRow($notebook, 'river', FeedbackType::Vocabulary);
    exportCollectionRow($notebook, 'in the end', FeedbackType::Phrase);
    exportCollectionRow($notebook, 'Articles', FeedbackType::GrammarNote);

    $collections = [
        ['vocabulary', 'vocabulary', 'Vocabulary'],
        ['phrases', 'phrases', 'Phrase'],
        ['grammar_notes', 'grammar-notes', 'Grammar note'],
        ['mistakes', 'mistakes', 'Mistake'],
    ];

    foreach ($collections as [$value, $stem, $kind]) {
        $response = exportCollectionDownload($value);
        $rows = ExportFileReader::rows($response, 'Collection items');

        expect($response->headers->get('Content-Disposition'))
            ->toContain('spoken-english-'.$stem.'-2026-12-01.xlsx')
            ->and(ExportFileReader::sheetNames($response))
            ->toBe(['Export info', 'Collection items'])
            ->and(ExportFileReader::header($response, 'Collection items'))
            ->toBe([
                'Source', 'Topic', 'Session date', 'Session status', 'Archived',
                'Question number', 'Notebook', 'Kind', 'Entry',
                'Meaning or correction', 'Why', 'Example',
                'Study item id', 'Starred', 'Status', 'Personal note',
                'Due on', 'Last rating', 'Times rated', 'Declined suggestion', 'Part',
            ])
            // One collection never borrows another's items.
            ->and(array_values(array_unique(array_map(
                fn (array $row): string => (string) $row[7],
                $rows,
            ))))->toBe([$kind])
            ->and(ExportFileReader::info($response)['File'])
            ->toBe('spoken-english-'.$stem.'-2026-12-01.xlsx')
            ->and(ExportFileReader::info($response)['Items'])
            ->toBe((string) count($rows));
    }
});

it('mirrors the Collections view by default, leaving unfinished and archived sessions out', function (): void {
    $finished = exportCollectionSession('Travel');
    $finishedQuestion = PracticeQuestion::factory()->for($finished)->create(['position' => 1]);
    exportCollectionEntry($finishedQuestion, FeedbackType::Vocabulary, ['content_text' => 'finished word']);

    $unfinished = exportCollectionSession('Job interview', finished: false);
    $unfinishedQuestion = PracticeQuestion::factory()->for($unfinished)->create(['position' => 1]);
    exportCollectionEntry($unfinishedQuestion, FeedbackType::Vocabulary, ['content_text' => 'unfinished word']);

    $archived = exportCollectionSession('Daily routine', archived: true);
    $archivedQuestion = PracticeQuestion::factory()->for($archived)->create(['position' => 1]);
    exportCollectionEntry($archivedQuestion, FeedbackType::Vocabulary, ['content_text' => 'archived word']);

    $notebook = Notebook::factory()->for(Topic::factory()->create(['name' => 'Reading']))->create(['name' => 'Nature reading']);
    exportCollectionRow($notebook, 'notebook word');

    $response = exportCollectionDownload('vocabulary');
    $rows = ExportFileReader::rows($response, 'Collection items');

    expect(exportCollectionEntries($response))->toBe(['finished word', 'notebook word'])
        ->and($rows[0][0])->toBe('Session')
        ->and($rows[0][3])->toBe('Finished')
        ->and($rows[0][4])->toBe('No')
        ->and($rows[1][0])->toBe('Notebook')
        ->and($rows[1][3])->toBe('')
        ->and($rows[1][4])->toBe('')
        ->and($rows[1][6])->toBe('Nature reading')
        ->and(ExportFileReader::info($response)['Sessions included'])
        ->toBe('Finished, non-archived sessions only')
        ->and(ExportFileReader::info($response)['Not included'])
        ->toContain('Items from unfinished and archived sessions.');
});

it('includes unfinished sessions only when the learner asks for them', function (): void {
    CarbonImmutable::setTestNow('2026-12-01 09:00:00');

    $finished = exportCollectionSession('Travel');
    exportCollectionEntry(PracticeQuestion::factory()->for($finished)->create(['position' => 1]), FeedbackType::Vocabulary, ['content_text' => 'finished word']);

    $unfinished = exportCollectionSession('Job interview', finished: false);
    exportCollectionEntry(PracticeQuestion::factory()->for($unfinished)->create(['position' => 1]), FeedbackType::Vocabulary, ['content_text' => 'unfinished word']);

    $archived = exportCollectionSession('Daily routine', archived: true);
    exportCollectionEntry(PracticeQuestion::factory()->for($archived)->create(['position' => 1]), FeedbackType::Vocabulary, ['content_text' => 'archived word']);

    $response = exportCollectionDownload('vocabulary', includeUnfinished: true);

    expect(exportCollectionEntries($response))->toBe(['finished word', 'unfinished word'])
        ->and($response->headers->get('Content-Disposition'))
        ->toContain('spoken-english-vocabulary-with-unfinished-2026-12-01.xlsx')
        ->and(ExportFileReader::info($response)['Sessions included'])
        ->toBe('Finished and unfinished sessions; archived excluded')
        ->and(ExportFileReader::info($response)['Not included'])
        ->toContain('Items from archived sessions.');
});

it('includes archived sessions only when the learner asks for them', function (): void {
    CarbonImmutable::setTestNow('2026-12-01 09:00:00');

    $finished = exportCollectionSession('Travel');
    exportCollectionEntry(PracticeQuestion::factory()->for($finished)->create(['position' => 1]), FeedbackType::Vocabulary, ['content_text' => 'finished word']);

    $unfinished = exportCollectionSession('Job interview', finished: false);
    exportCollectionEntry(PracticeQuestion::factory()->for($unfinished)->create(['position' => 1]), FeedbackType::Vocabulary, ['content_text' => 'unfinished word']);

    $archived = exportCollectionSession('Daily routine', archived: true);
    exportCollectionEntry(PracticeQuestion::factory()->for($archived)->create(['position' => 1]), FeedbackType::Vocabulary, ['content_text' => 'archived word']);

    $response = exportCollectionDownload('vocabulary', includeArchived: true);
    $rows = ExportFileReader::rows($response, 'Collection items');

    expect(exportCollectionEntries($response))->toBe(['finished word', 'archived word'])
        ->and($response->headers->get('Content-Disposition'))
        ->toContain('spoken-english-vocabulary-with-archived-2026-12-01.xlsx')
        ->and(ExportFileReader::info($response)['Sessions included'])
        ->toBe('Finished sessions, including archived; unfinished excluded')
        ->and(ExportFileReader::info($response)['Not included'])
        ->toContain('Items from unfinished sessions.')
        // The archived session is named as such in the file itself.
        ->and($rows[1][3])->toBe('Finished')
        ->and($rows[1][4])->toBe('Yes');
});

it('reaches a session that is both unfinished and archived only when both options are on', function (): void {
    CarbonImmutable::setTestNow('2026-12-01 09:00:00');

    $both = exportCollectionSession('Lost session', finished: false, archived: true);
    exportCollectionEntry(PracticeQuestion::factory()->for($both)->create(['position' => 1]), FeedbackType::Vocabulary, ['content_text' => 'both word']);

    expect(exportCollectionEntries(exportCollectionDownload('vocabulary')))->toBe([])
        ->and(exportCollectionEntries(exportCollectionDownload('vocabulary', includeUnfinished: true)))->toBe([])
        ->and(exportCollectionEntries(exportCollectionDownload('vocabulary', includeArchived: true)))->toBe([]);

    $response = exportCollectionDownload('vocabulary', includeUnfinished: true, includeArchived: true);

    expect(exportCollectionEntries($response))->toBe(['both word'])
        ->and($response->headers->get('Content-Disposition'))
        ->toContain('spoken-english-vocabulary-with-unfinished-and-archived-2026-12-01.xlsx')
        ->and(ExportFileReader::info($response)['Sessions included'])
        ->toBe('All sessions, including unfinished and archived');
});

it('keeps the same spelling from a session and each notebook as separate items', function (): void {
    $session = exportCollectionSession('Travel');
    $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);
    $sessionEntry = exportCollectionEntry($question, FeedbackType::Vocabulary, [
        'content_text' => 'bank',
        'correction_text' => 'river edge, raised ground',
    ]);

    $nature = Notebook::factory()->for(Topic::factory()->create(['name' => 'Reading']))->create(['name' => 'Nature reading']);
    $natureEntry = exportCollectionRow($nature, 'bank', FeedbackType::Vocabulary, [
        'correction_text' => 'the side of a river',
    ]);

    $money = Notebook::factory()->for(Topic::factory()->create(['name' => 'Money']))->create(['name' => 'Money words']);
    $moneyEntry = exportCollectionRow($money, 'bank', FeedbackType::Vocabulary, [
        'correction_text' => 'a financial institution',
    ]);

    // A star on one scoped item must not move to either look-alike.
    app(SaveItemMark::class)->handle(
        FeedbackType::Vocabulary,
        (string) $natureEntry->collection_key,
        true,
        null,
    );

    $response = exportCollectionDownload('vocabulary');
    $rows = ExportFileReader::rows($response, 'Collection items');

    $sessionRow = exportCollectionRowById($rows, (string) $sessionEntry->collection_key);
    $natureRow = exportCollectionRowById($rows, (string) $natureEntry->collection_key);
    $moneyRow = exportCollectionRowById($rows, (string) $moneyEntry->collection_key);

    expect($rows)->toHaveCount(3)
        ->and(ExportFileReader::info($response)['Items'])->toBe('3')
        ->and($sessionRow[1])->toBe('Travel')
        ->and($natureRow[1])->toBe('Reading')
        ->and($moneyRow[1])->toBe('Money')
        ->and($natureRow[13])->toBe('Yes')
        ->and($sessionRow[13])->toBe('')
        ->and($moneyRow[13])->toBe('')
        ->and($sessionRow[12])->not->toBe($natureRow[12])
        ->and($natureRow[12])->not->toBe($moneyRow[12]);
});

it('continues a long meaning on further rows instead of cutting it short', function (): void {
    $session = exportCollectionSession('Travel');
    $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);
    $meaning = str_repeat('a long meaning ', 4_000);

    exportCollectionEntry($question, FeedbackType::Vocabulary, [
        'content_text' => 'long word',
        'correction_text' => $meaning,
    ]);

    $rows = ExportFileReader::rows(exportCollectionDownload('vocabulary'), 'Collection items');

    expect($rows)->toHaveCount(2)
        ->and(implode('', array_map(fn (array $row): string => (string) $row[9], $rows)))->toBe($meaning)
        ->and($rows[0][20])->toBe('')
        ->and($rows[1][20])->toBe('2 of 2')
        // The columns naming the item are written again, so the continuation
        // row still says whose words it belongs to.
        ->and($rows[1][0])->toBe('Session')
        ->and($rows[1][1])->toBe('Travel')
        ->and($rows[1][8])->toBe('');
});

it('keeps learner text that looks like a formula inert', function (): void {
    $session = exportCollectionSession('Travel');
    $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);
    $formula = '=HYPERLINK("http://example.test","click")';

    exportCollectionEntry($question, FeedbackType::Vocabulary, [
        'content_text' => 'link',
        'correction_text' => $formula,
    ]);

    $response = exportCollectionDownload('vocabulary');
    $rows = ExportFileReader::rows($response, 'Collection items');

    expect((string) $rows[0][9])->toBe($formula)
        ->and(ExportFileReader::formulaCount($response))->toBe(0);
});

it('exports a long collection whole, across more than one page', function (): void {
    $session = exportCollectionSession('Travel');
    $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);

    foreach (range(1, 250) as $number) {
        exportCollectionEntry($question, FeedbackType::Vocabulary, [
            'content_text' => 'word-'.$number,
            'correction_text' => 'meaning '.$number,
        ]);
    }

    $response = exportCollectionDownload('vocabulary');
    $rows = ExportFileReader::rows($response, 'Collection items');

    expect($rows)->toHaveCount(250)
        ->and($rows[0][8])->toBe('word-1')
        ->and($rows[249][8])->toBe('word-250')
        ->and(ExportFileReader::info($response)['Items'])->toBe('250');
});

it('refuses session-state options for a scope that already carries every session', function (): void {
    $this->post(route('settings.export.download'), [
        'scope' => 'all_data',
        'include_unfinished' => '1',
    ])->assertSessionHasErrors('include_unfinished');

    $this->post(route('settings.export.download'), [
        'scope' => 'sessions_only',
        'include_archived' => '1',
    ])->assertSessionHasErrors('include_archived');

    expect(ExportFileReader::tempFiles())->toBe([]);
});
