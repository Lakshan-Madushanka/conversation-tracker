<?php

declare(strict_types=1);

use App\Actions\Collections\SaveItemMark;
use App\Actions\Collections\SaveItemNotes;
use App\Actions\Reviews\DeclineStatusSuggestion;
use App\Actions\Reviews\SyncReviewSchedule;
use App\Enums\CollectionItemStatus;
use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Models\CollectionItemMark;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Rating;
use App\Models\Review;
use App\Models\ReviewSchedule;
use App\Models\Topic;
use App\Support\NotebookIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ExportFileReader;

/**
 * The all-data export: the learner's notebooks and the marks they put on
 * individual items, beside the sessions Step 1 already carried.
 *
 * The tests here are written the way the learner would notice a mistake. A word
 * that quietly merged with another, a star that moved to the wrong item, or a
 * description that arrived cut short is a broken backup even when the download
 * said it succeeded.
 */
afterEach(function (): void {
    CarbonImmutable::setTestNow();
    ExportFileReader::clearTempFiles();
});

/** The all-data download, posted the way the panel posts it. */
function allDataDownload(): TestResponse
{
    return test()->post(route('settings.export.download'), ['scope' => 'all_data'])->assertOk();
}

/**
 * One saved row of a notebook's box, in the order the editor stores it.
 *
 * @param  array<string, mixed>  $attributes
 */
function allDataRow(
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

/**
 * One saved row of a session's box.
 *
 * @param  array<string, mixed>  $attributes
 */
function allDataEntry(PracticeQuestion $question, FeedbackType $type, array $attributes = []): PracticeFeedbackEntry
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

/** Put a star, a status and a personal note on one scoped item the way the app does. */
function allDataMark(
    FeedbackType $kind,
    string $identity,
    ?bool $starred = null,
    ?CollectionItemStatus $status = null,
    string $notes = '',
): void {
    app(SaveItemMark::class)->handle($kind, $identity, $starred, $status);

    if ($notes === '') {
        return;
    }

    // Notes are saved against the version the screen last read, so the helper
    // reads it the same way instead of guessing at it.
    $version = (int) CollectionItemMark::query()
        ->where('kind', $kind->value)
        ->where('item_key', CollectionItemMark::keyFor($kind, $identity))
        ->value('notes_version');

    app(SaveItemNotes::class)->handle($kind, $identity, '<p>'.$notes.'</p>', $version);
}

/**
 * The learner's rating history for one scoped item, which is the only thing a
 * stored schedule is a copy of, and the rating rows themselves. One review per
 * rating, because a review scores an item once.
 *
 * @param  list<ReviewRating>  $ratings
 * @return list<Rating>
 */
function allDataRatings(FeedbackType $kind, string $identity, array $ratings): array
{
    $created = [];

    foreach ($ratings as $rating) {
        $review = Review::query()->create(['is_daily_review' => true]);

        $created[] = Rating::query()->create([
            'review_id' => $review->id,
            'kind' => $kind,
            'item_identity' => $identity,
            'rating' => $rating,
            'unique_key' => Rating::keyFor($review->id, $kind, $identity),
        ]);
    }

    app(SyncReviewSchedule::class)->handle((int) $review->user_id, $kind, $identity);

    return $created;
}

/** The learner said "Not now" to one status suggestion, for the run that began with a rating. */
function allDataDecline(
    FeedbackType $kind,
    string $identity,
    CollectionItemStatus $status,
    Rating $runStarted,
): void {
    app(DeclineStatusSuggestion::class)->handle($kind, $identity, $status, $runStarted->id);
}

/** One finished session with one question, so a session item exists to compare with. */
function allDataSession(string $topic, CarbonImmutable $date): PracticeSession
{
    return PracticeSession::factory()->finished()->create([
        'topic_id' => Topic::factory()->create(['name' => $topic]),
        'session_date' => $date,
    ]);
}

/**
 * The Feedback rows of one session word, found by its text rather than by a
 * row number, so a change of column order cannot hide a wrong mark.
 *
 * @return array<int, mixed>
 */
function allDataFeedbackRow(TestResponse $response, string $entry): array
{
    foreach (ExportFileReader::rows($response, 'Feedback') as $row) {
        if ((string) $row[4] === $entry) {
            return $row;
        }
    }

    throw new RuntimeException('no Feedback row for '.$entry);
}

/**
 * The Notebook entries rows whose saved word is the given text.
 *
 * @return list<array<int, mixed>>
 */
function allDataNotebookRows(TestResponse $response, string $entry): array
{
    return array_values(array_filter(
        ExportFileReader::rows($response, 'Notebook entries'),
        fn (array $row): bool => (string) $row[3] === $entry,
    ));
}

describe('the all-data workbook', function (): void {
    it('carries sessions and notebooks in one file named for its scope', function (): void {
        CarbonImmutable::setTestNow('2026-12-01 09:00:00');

        $session = allDataSession('Travel', CarbonImmutable::parse('2026-11-20 10:00:00'));
        $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);
        allDataEntry($question, FeedbackType::Vocabulary, ['content_text' => 'itinerary']);

        Notebook::factory()->for(Topic::factory()->create(['name' => 'Reading']))
            ->create(['name' => 'Nature reading']);

        $response = test()->post(route('settings.export.download'), ['scope' => 'all_data'])->assertOk();

        expect($response->headers->get('Content-Disposition'))
            ->toContain('spoken-english-all-data-2026-12-01.xlsx')
            ->and(ExportFileReader::sheetNames($response))
            ->toBe([
                'Export info', 'Sessions', 'Feedback', 'Notebooks', 'Notebook entries',
                'Review history', 'Custom reviews', 'Custom review items', 'Custom attempts',
            ])
            ->and(ExportFileReader::rows($response, 'Sessions'))->toHaveCount(1)
            ->and(ExportFileReader::rows($response, 'Notebooks'))->toHaveCount(1);
    });

    it('exports notebook names, shared topics, rich descriptions and saved entries', function (): void {
        $notebook = Notebook::factory()->for(Topic::factory()->create(['name' => 'Reading']))
            ->create([
                'name' => 'Nature reading',
                'description_html' => '<p>Chapters about <strong>rivers</strong>.</p>',
                'description_text' => 'Chapters about rivers.',
            ]);
        allDataRow($notebook, 'bank', FeedbackType::Vocabulary, [
            'correction_text' => 'the side of a river',
            'example' => 'We sat on the bank.',
        ]);
        allDataRow($notebook, 'Use the past tense here.', FeedbackType::GrammarNote);

        $response = allDataDownload();

        expect(ExportFileReader::header($response, 'Notebooks'))->toBe([
            'Notebook', 'Topic', 'Description', 'Words', 'Phrases', 'Grammar notes', 'Part',
        ])
            ->and(array_map(
                fn (array $row): array => [
                    (string) $row[0],
                    (string) $row[1],
                    (string) $row[2],
                    (int) $row[3],
                    (int) $row[4],
                    (int) $row[5],
                    (string) $row[6],
                ],
                ExportFileReader::rows($response, 'Notebooks'),
            ))->toBe([['Nature reading', 'Reading', 'Chapters about rivers.', 1, 0, 1, '']])
            ->and(ExportFileReader::header($response, 'Notebook entries'))->toBe([
                'Notebook', 'Topic', 'Kind', 'Entry', 'Meaning or correction', 'Example',
                'Study item id', 'Starred', 'Status', 'Personal note',
                'Due on', 'Last rating', 'Times rated', 'Declined suggestion', 'Part',
            ])
            ->and(array_map(
                fn (array $row): array => array_slice($row, 0, 6),
                ExportFileReader::rows($response, 'Notebook entries'),
            ))->toBe([
                ['Nature reading', 'Reading', 'Grammar note', 'Use the past tense here.', '', ''],
                ['Nature reading', 'Reading', 'Vocabulary', 'bank', 'the side of a river', 'We sat on the bank.'],
            ])
            ->and(ExportFileReader::text($response))->not->toContain('<strong>');
    });

    it('states honestly what an all-data file covers and what it leaves out', function (): void {
        $info = ExportFileReader::info(allDataDownload());

        expect($info['Not included'])
            ->toBe('Your app settings, which are not part of your saved learning data.')
            ->and($info['Includes'])
            ->toContain('practice session')
            ->toContain('notebook')
            // Steps 1 and 2 promised sessions and notebooks; Step 3 kept the
            // file's word about history too, so it cannot still say it is missing.
            ->toContain('Review history');
    });

    it('counts the notebooks and entries the file carried', function (): void {
        $notebook = Notebook::factory()->create(['name' => 'Nature reading']);
        allDataRow($notebook, 'bank');
        allDataRow($notebook, 'river', FeedbackType::Phrase);

        $session = allDataSession('Travel', CarbonImmutable::parse('2026-11-20 10:00:00'));
        $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);
        allDataEntry($question, FeedbackType::Vocabulary, ['content_text' => 'itinerary']);

        $info = ExportFileReader::info(allDataDownload());

        expect($info['Notebooks'])->toBe('1')
            ->and($info['Notebook entries'])->toBe('2')
            ->and($info['Sessions'])->toBe('1')
            ->and($info['Questions'])->toBe('1');
    });
});

describe('one spelling, three separate items', function (): void {
    it('keeps a session word and the same word in two notebooks apart', function (): void {
        $session = allDataSession('Money', CarbonImmutable::parse('2026-11-20 10:00:00'));
        $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);
        allDataEntry($question, FeedbackType::Vocabulary, [
            'content_text' => 'bank',
            'correction_text' => 'a financial institution',
        ]);

        $nature = Notebook::factory()->for(Topic::factory()->create(['name' => 'Reading']))
            ->create(['name' => 'Nature reading']);
        allDataRow($nature, 'bank', FeedbackType::Vocabulary, [
            'correction_text' => 'the side of a river',
        ]);

        $city = Notebook::factory()->for(Topic::factory()->create(['name' => 'Travel']))
            ->create(['name' => 'City notes']);
        allDataRow($city, 'bank', FeedbackType::Vocabulary, [
            'correction_text' => 'the raised edge of a path',
        ]);

        $response = allDataDownload();
        $notebookRows = allDataNotebookRows($response, 'bank');

        expect(ExportFileReader::rows($response, 'Feedback'))->toHaveCount(1)
            ->and($notebookRows)->toHaveCount(2)
            ->and($notebookRows[0][0])->toBe('City notes')
            ->and($notebookRows[0][4])->toBe('the raised edge of a path')
            ->and($notebookRows[1][0])->toBe('Nature reading')
            ->and($notebookRows[1][4])->toBe('the side of a river')
            ->and(allDataFeedbackRow($response, 'bank')[5])->toBe('a financial institution')
            // Three identities: the session word shares its normalised text, and
            // each notebook keys its own, so nothing can quietly become one item.
            ->and($notebookRows[0][6])->not->toBe($notebookRows[1][6])
            ->and($notebookRows[0][6])->toBe(NotebookIdentity::wordKey($city->id, 'bank'))
            ->and(allDataFeedbackRow($response, 'bank')[8])->toBe('bank');
    });

    it('refuses to merge matching text held under different kinds', function (): void {
        $notebook = Notebook::factory()->create(['name' => 'Nature reading']);
        allDataRow($notebook, 'catch up', FeedbackType::Vocabulary, ['correction_text' => 'a verb']);
        allDataRow($notebook, 'catch up', FeedbackType::Phrase, ['correction_text' => 'an expression']);

        // A word and a phrase are one spelling under two kinds, so the marks the
        // learner gives them are separate even where the identity reads the same.
        allDataMark(FeedbackType::Vocabulary, NotebookIdentity::wordKey($notebook->id, 'catch up'), true);

        $rows = allDataNotebookRows(allDataDownload(), 'catch up');

        expect($rows)->toHaveCount(2)
            ->and(array_map(fn (array $row): string => (string) $row[2], $rows))->toBe(['Phrase', 'Vocabulary'])
            ->and(array_map(fn (array $row): string => (string) $row[4], $rows))->toBe(['an expression', 'a verb'])
            // The star stayed with the word and never reached the phrase.
            ->and(array_map(fn (array $row): string => (string) $row[7], $rows))->toBe(['', 'Yes']);
    });
});

describe('what the learner saved stays as the learner saved it', function (): void {
    it('keeps comma-separated meanings as one item', function (): void {
        $notebook = Notebook::factory()->create(['name' => 'Nature reading']);
        $meaning = 'river edge, raised ground beside water, bank of a snowdrift';
        allDataRow($notebook, 'bank', FeedbackType::Vocabulary, ['correction_text' => $meaning]);

        $rows = allDataNotebookRows(allDataDownload(), 'bank');

        expect($rows)->toHaveCount(1)
            ->and($rows[0][4])->toBe($meaning)
            ->and($rows[0][6])->toBe(NotebookIdentity::wordKey($notebook->id, 'bank'));
    });

    it('keeps repeated notebook rows as the rows they are', function (): void {
        $notebook = Notebook::factory()->create(['name' => 'Nature reading']);
        allDataRow($notebook, 'bank', FeedbackType::Vocabulary, ['correction_text' => 'river edge']);
        allDataRow($notebook, 'bank', FeedbackType::Vocabulary, ['correction_text' => 'river edge']);

        $rows = ExportFileReader::rows(allDataDownload(), 'Notebook entries');

        expect($rows)->toHaveCount(2)
            ->and($rows[0][3])->toBe('bank')
            ->and($rows[1][3])->toBe('bank')
            // Two saved rows of one word are one study item, so they carry the
            // same identity and the same marks rather than inventing a second.
            ->and($rows[0][6])->toBe($rows[1][6]);
    });

    it('keeps two grammar notes with the same words as two items', function (): void {
        $notebook = Notebook::factory()->create(['name' => 'Nature reading']);
        allDataRow($notebook, 'Use the past tense here.', FeedbackType::GrammarNote);
        allDataRow($notebook, 'Use the past tense here.', FeedbackType::GrammarNote);

        $rows = allDataNotebookRows(allDataDownload(), 'Use the past tense here.');

        expect($rows)->toHaveCount(2)
            ->and($rows[0][2])->toBe('Grammar note')
            ->and($rows[0][6])->not->toBe($rows[1][6]);
    });

    it('carries an empty notebook and a notebook with no entries honestly', function (): void {
        Notebook::factory()->create(['name' => 'Nothing saved yet']);

        $response = allDataDownload();

        expect(ExportFileReader::rows($response, 'Notebooks'))->toHaveCount(1)
            ->and(ExportFileReader::rows($response, 'Notebook entries'))->toBe([])
            ->and(ExportFileReader::info($response)['Notebooks'])->toBe('1')
            ->and(ExportFileReader::info($response)['Notebook entries'])->toBe('0');
    });

    it('continues a notebook description too long for one cell', function (): void {
        $description = str_repeat('A long chapter about the river and its banks. ', 1_600);

        $notebook = Notebook::factory()->create([
            'name' => 'Nature reading',
            'description_text' => $description,
        ]);
        allDataRow($notebook, 'bank');

        $response = allDataDownload();
        $rows = ExportFileReader::rows($response, 'Notebooks');

        expect($rows)->toHaveCount(3)
            ->and(implode('', array_map(fn (array $row): string => (string) $row[2], $rows)))->toBe($description)
            ->and($rows[0][6])->toBe('')
            ->and($rows[1][6])->toBe('2 of 3')
            ->and($rows[1][0])->toBe('Nature reading')
            ->and($rows[2][6])->toBe('3 of 3')
            ->and(ExportFileReader::info($response)['Long text'])
            ->toBe('A cell longer than a spreadsheet can hold continues on the rows below it, marked in the Part column. Nothing is cut short.');
    });

    it('continues a meaning, an example and a grammar note that overflow a cell', function (): void {
        $meaning = str_repeat('river edge, raised ground. ', 1_400);
        $example = str_repeat('We sat by the bank every evening. ', 1_200);
        $note = str_repeat('Use the past tense for a finished evening. ', 1_100);

        $notebook = Notebook::factory()->create(['name' => 'Nature reading']);
        allDataRow($notebook, 'bank', FeedbackType::Vocabulary, [
            'correction_text' => $meaning,
            'example' => $example,
        ]);
        allDataRow($notebook, $note, FeedbackType::GrammarNote);

        $rows = ExportFileReader::rows(allDataDownload(), 'Notebook entries');

        $meanings = implode('', array_map(fn (array $row): string => (string) $row[4], $rows));
        $examples = implode('', array_map(fn (array $row): string => (string) $row[5], $rows));

        expect($meanings)->toContain($meaning)
            ->and($examples)->toContain($example)
            ->and(count($rows))->toBeGreaterThan(3)
            ->and(implode('', array_map(fn (array $row): string => (string) $row[3], $rows)))->toContain($note);
    });
});

describe('the learner marks belong to one item only', function (): void {
    it('attaches stars, statuses and personal notes to the correct scoped item', function (): void {
        $session = allDataSession('Money', CarbonImmutable::parse('2026-11-20 10:00:00'));
        $question = PracticeQuestion::factory()->for($session)->create(['position' => 1]);
        allDataEntry($question, FeedbackType::Vocabulary, [
            'content_text' => 'bank',
            'correction_text' => 'a financial institution',
        ]);

        $nature = Notebook::factory()->create(['name' => 'Nature reading']);
        allDataRow($nature, 'bank', FeedbackType::Vocabulary, ['correction_text' => 'river edge']);

        $city = Notebook::factory()->create(['name' => 'City notes']);
        allDataRow($city, 'bank', FeedbackType::Vocabulary, ['correction_text' => 'path edge']);

        allDataMark(
            FeedbackType::Vocabulary,
            NotebookIdentity::wordKey($nature->id, 'bank'),
            true,
            CollectionItemStatus::StillDifficult,
            'mind the river meaning',
        );
        allDataMark(
            FeedbackType::Vocabulary,
            'bank',
            false,
            CollectionItemStatus::Learned,
        );

        $response = allDataDownload();
        $notebookRows = allDataNotebookRows($response, 'bank');
        $sessionRow = allDataFeedbackRow($response, 'bank');

        expect($notebookRows[1][7])->toBe('Yes')
            ->and($notebookRows[1][8])->toBe('Still difficult')
            ->and($notebookRows[1][9])->toBe('mind the river meaning')
            // The other notebook's same-spelling word borrows nothing.
            ->and(array_slice($notebookRows[0], 7, 3))->toBe(['', '', ''])
            // The session word keeps its own marks, held under its own identity.
            ->and($sessionRow[9])->toBe('')
            ->and($sessionRow[10])->toBe('Learned');
    });

    it('attaches review schedules and suggestion declines to the correct scope', function (): void {
        CarbonImmutable::setTestNow('2026-12-01 09:00:00');

        $nature = Notebook::factory()->create(['name' => 'Nature reading']);
        allDataRow($nature, 'bank', FeedbackType::Vocabulary, ['correction_text' => 'river edge']);

        $city = Notebook::factory()->create(['name' => 'City notes']);
        allDataRow($city, 'bank', FeedbackType::Vocabulary, ['correction_text' => 'path edge']);

        $natureKey = NotebookIdentity::wordKey($nature->id, 'bank');

        $ratings = allDataRatings(FeedbackType::Vocabulary, $natureKey, [ReviewRating::Hard, ReviewRating::Okay]);
        allDataDecline(FeedbackType::Vocabulary, $natureKey, CollectionItemStatus::Learned, $ratings[0]);

        $response = allDataDownload();
        $rows = allDataNotebookRows($response, 'bank');
        $natureRow = $rows[1];

        expect(ReviewSchedule::query()->where('item_identity', $natureKey)->exists())->toBeTrue()
            ->and($natureRow[10])->toBe(CarbonImmutable::parse('2026-12-04')->format('Y-m-d'))
            ->and($natureRow[11])->toBe('Okay')
            // A count arrives as a number, so the learner can sort by it.
            ->and((int) $natureRow[12])->toBe(2)
            ->and($natureRow[13])->toBe('Learned')
            // Nothing of the nature word's schedule travels to the other notebook.
            ->and(array_slice($rows[0], 10, 4))->toBe(['', '', '', ''])
            ->and(ExportFileReader::rows($response, 'Feedback'))->toBe([]);
    });

    it('leaves study columns empty for an item the learner never marked', function (): void {
        $notebook = Notebook::factory()->create(['name' => 'Nature reading']);
        allDataRow($notebook, 'bank');
        allDataRow($notebook, 'river', FeedbackType::Phrase);

        $rows = ExportFileReader::rows(allDataDownload(), 'Notebook entries');

        expect($rows)->toHaveCount(2)
            ->and($rows[0][6])->toBe(NotebookIdentity::wordKey($notebook->id, 'river'))
            ->and(array_slice($rows[0], 7, 7))->toBe(array_fill(0, 7, ''));
    });
});

describe('a wider export changes nothing the learner did', function (): void {
    it('writes no notebook or study state while exporting all data', function (): void {
        $notebook = Notebook::factory()->create(['name' => 'Nature reading']);
        allDataRow($notebook, 'bank');
        allDataMark(FeedbackType::Vocabulary, NotebookIdentity::wordKey($notebook->id, 'bank'), true);

        $tables = [
            'topics', 'notebooks', 'practice_feedback_entries', 'practice_sessions',
            'practice_questions', 'collection_item_marks', 'review_schedules',
            'review_suggestion_declines', 'ratings', 'reviews',
        ];

        $before = [];

        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->get()
                ->map(fn (object $row): string => (string) json_encode($row))->all();
        }

        allDataDownload();

        foreach ($tables as $table) {
            expect($before[$table])->toBe(
                DB::table($table)->get()->map(fn (object $row): string => (string) json_encode($row))->all(),
            );
        }
    });

    it('hands over a valid all-data file when the learner has saved nothing yet', function (): void {
        $response = allDataDownload();

        expect(ExportFileReader::sheetNames($response))
            ->toBe([
                'Export info', 'Sessions', 'Feedback', 'Notebooks', 'Notebook entries',
                'Review history', 'Custom reviews', 'Custom review items', 'Custom attempts',
            ])
            ->and(ExportFileReader::rows($response, 'Notebooks'))->toBe([])
            ->and(ExportFileReader::rows($response, 'Notebook entries'))->toBe([])
            ->and(ExportFileReader::info($response)['Notebooks'])->toBe('0')
            ->and(ExportFileReader::info($response)['Notebook entries'])->toBe('0');
    });

    it('keeps saying notebooks are omitted when the learner asks for sessions only', function (): void {
        $notebook = Notebook::factory()->create(['name' => 'Nature reading']);
        allDataRow($notebook, 'bank');

        $response = test()->post(route('settings.export.download'), ['scope' => 'sessions_only'])->assertOk();

        expect(ExportFileReader::sheetNames($response))->toBe(['Export info', 'Sessions', 'Feedback'])
            ->and(ExportFileReader::info($response)['Not included'])
            ->toBe('Notebooks and the study state saved on them. Review history and custom reviews.')
            ->and(ExportFileReader::text($response))->not->toContain('Nature reading')
            ->and(ExportFileReader::text($response))->not->toContain('Notebook entries');
    });
});
