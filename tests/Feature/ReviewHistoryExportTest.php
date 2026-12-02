<?php

declare(strict_types=1);

use App\Actions\CustomReviews\PruneCustomReviewItems;
use App\Actions\Reviews\RecordRating;
use App\Enums\CustomReviewAttemptStatus;
use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Models\CustomReview;
use App\Models\CustomReviewAttempt;
use App\Models\CustomReviewAttemptItem;
use App\Models\CustomReviewItem;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Rating;
use App\Models\Review;
use App\Models\ReviewItem;
use App\Models\Topic;
use App\Support\ExportWorkbook;
use App\Support\ReviewExercises;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\ExportFileReader;

/**
 * The all-data file's practice history: the sittings the learner rated, the
 * sets they saved, and the attempts they made at those sets.
 *
 * The line this feature must not blur is the one the app draws everywhere else.
 * A rating belongs to the sitting that holds it, a snapshot belongs to the
 * attempt that took it, and an item whose source is gone stays gone — its
 * snapshot keeps its own words instead of picking up a same-spelling word from
 * somewhere else.
 */
afterEach(function (): void {
    CarbonImmutable::setTestNow();
    ExportFileReader::clearTempFiles();
});

/** The all-data download, posted the way the panel posts it. */
function historyDownload(): TestResponse
{
    return test()->post(route('settings.export.download'), ['scope' => 'all_data'])->assertOk();
}

/** One board, with one saved word, and that word's scoped identity. */
function historyWord(string $notebookName, string $word, string $meaning): array
{
    $notebook = Notebook::factory()->for(Topic::query()->firstOrCreate(['name' => $notebookName]))
        ->create(['name' => $notebookName]);

    $entry = PracticeFeedbackEntry::factory()->for($notebook)->create([
        'practice_question_id' => null,
        'type' => FeedbackType::Vocabulary,
        'position' => 0,
        'content_text' => $word,
        'correction_text' => $meaning,
        'reason' => '',
        'example' => '',
        'example_html' => [],
    ]);

    return [$notebook, $entry, (string) $entry->collection_key];
}

/**
 * One sitting the learner worked through and rated, shaped the way the app
 * leaves it: the items first, then a rating per item, then the finish.
 *
 * @param  array<int, array{kind: FeedbackType, identity: string, rating: ReviewRating}>  $rated
 */
function historySitting(bool $daily, CarbonImmutable $finishedOn, array $rated): Review
{
    $review = Review::query()->create([
        'is_daily_review' => $daily,
        'is_custom_review' => ! $daily,
        'completed_on' => $finishedOn->toDateString(),
        'finished_at' => $finishedOn,
    ]);

    foreach ($rated as $index => $entry) {
        ReviewItem::query()->create([
            'review_id' => $review->id,
            'position' => $index + 1,
            'kind' => $entry['kind'],
            'item_identity' => $entry['identity'],
            'exercise' => ReviewExercises::kindOf($entry['kind']),
        ]);

        app(RecordRating::class)->handle($review, $entry['kind'], $entry['identity'], $entry['rating']);
    }

    return $review;
}

/** The Review history rows of one sitting, newest written last. */
function historyRows(TestResponse $response): array
{
    return ExportFileReader::rows($response, 'Review history');
}

/** One saved custom review, its members, and one finished attempt at it. */
function historyAttempt(
    string $name,
    CustomReviewAttemptStatus $status,
    array $items,
): CustomReviewAttempt {
    $review = CustomReview::factory()->finished()->create(['name' => $name]);

    foreach ($items as $identity => $attributes) {
        CustomReviewItem::factory()->create([
            'custom_review_id' => $review->id,
            'kind' => FeedbackType::Vocabulary,
            'item_identity' => $identity,
        ]);
    }

    $attempt = CustomReviewAttempt::factory()->create([
        'custom_review_id' => $review->id,
        'number' => 1,
        'status' => $status,
        'started_at' => CarbonImmutable::parse('2026-11-28 19:00:00'),
        'finished_at' => $status->isFinished() ? CarbonImmutable::parse('2026-11-28 19:12:00') : null,
    ]);

    foreach ($items as $identity => $attributes) {
        CustomReviewAttemptItem::factory()->create(array_merge([
            'custom_review_attempt_id' => $attempt->id,
            'item_identity' => $identity,
            'snapshot_text' => $attributes['snapshot_text'],
            'snapshot' => [
                'kind' => FeedbackType::Vocabulary->value,
                'exercise' => 'flashcard',
                'item_identity' => $identity,
                'label' => 'Word',
                'front' => $attributes['snapshot_text'],
                'meaning' => $attributes['meaning'],
                'example' => null,
            ],
            'topic' => $attributes['topic'] ?? 'Nature reading',
            'session_date' => null,
            'source_session_id' => null,
            'source_url' => null,
            'snapshot_taken_at' => CarbonImmutable::parse('2026-11-28 19:00:00'),
        ], $attributes['item'] ?? []));
    }

    return $attempt;
}

describe('the sittings the learner rated', function (): void {
    it('carries every rating with the sitting, the item and the day it was given', function (): void {
        CarbonImmutable::setTestNow('2026-12-01 09:00:00');

        [, , $bankKey] = historyWord('Nature reading', 'bank', 'river edge');
        $review = historySitting(true, CarbonImmutable::parse('2026-11-27 20:30:00'), [
            ['kind' => FeedbackType::Vocabulary, 'identity' => $bankKey, 'rating' => ReviewRating::Hard],
        ]);

        $response = historyDownload();

        expect(ExportFileReader::header($response, 'Review history'))->toBe([
            'Review id', 'Review type', 'Finished on', 'Position', 'Kind', 'Exercise',
            'Study item id', 'Item', 'Rating', 'Rated on', 'Part',
        ])
            ->and(historyRows($response))->toBe([[
                $review->id,
                'Daily review',
                '2026-11-27',
                1,
                'Vocabulary',
                'Flashcards',
                $bankKey,
                'bank',
                'Hard',
                '2026-12-01',
                '',
            ]])
            // The schedule the rating produced is still on the item's own row,
            // which is where Step 2 put it.
            ->and(ExportFileReader::rows($response, 'Notebook entries')[0][11])->toBe('Hard');
    });

    it('tells a quick sitting apart from a daily one', function (): void {
        [, , $bankKey] = historyWord('Nature reading', 'bank', 'river edge');

        historySitting(true, CarbonImmutable::parse('2026-11-27 20:30:00'), [
            ['kind' => FeedbackType::Vocabulary, 'identity' => $bankKey, 'rating' => ReviewRating::Easy],
        ]);
        historySitting(false, CarbonImmutable::parse('2026-11-28 07:15:00'), [
            ['kind' => FeedbackType::Vocabulary, 'identity' => $bankKey, 'rating' => ReviewRating::Okay],
        ]);

        $rows = historyRows(historyDownload());

        expect($rows)->toHaveCount(2)
            ->and($rows[0][1])->toBe('Daily review')
            ->and($rows[1][1])->toBe('Quick review')
            // One rating per sitting, so neither row can be read as the other's.
            ->and($rows[0][8])->toBe('Easy')
            ->and($rows[1][8])->toBe('Okay')
            ->and($rows[0][0])->not->toBe($rows[1][0]);
    });

    it('keeps rating history out of the custom-attempt sheet', function (): void {
        [, , $bankKey] = historyWord('Nature reading', 'bank', 'river edge');

        historySitting(true, CarbonImmutable::parse('2026-11-27 20:30:00'), [
            ['kind' => FeedbackType::Vocabulary, 'identity' => $bankKey, 'rating' => ReviewRating::Hard],
        ]);
        historyAttempt('Morning words', CustomReviewAttemptStatus::Completed, [
            $bankKey => ['snapshot_text' => 'bank', 'meaning' => 'river edge', 'item' => [
                'rating' => ReviewRating::Easy,
                'rated_at' => CarbonImmutable::parse('2026-11-28 19:05:00'),
            ]],
        ]);

        $response = historyDownload();
        $history = historyRows($response);
        $attempts = ExportFileReader::rows($response, 'Custom attempts');

        expect($history)->toHaveCount(1)
            ->and($history[0][8])->toBe('Hard')
            ->and($attempts)->toHaveCount(1)
            ->and($attempts[0][14])->toBe('Easy')
            // An attempt rating never reads as a sitting rating, or the other way.
            ->and(ExportFileReader::rows($response, 'Review history'))
            ->not->toContain([1, 'Daily review', '2026-11-27', 1, 'Vocabulary', 'Flashcards', $bankKey, 'bank', 'Easy', '2026-11-28', '']);
    });

    it('carries a past question a sitting rated by its own words', function (): void {
        $session = PracticeSession::factory()->finished()->create([
            'topic_id' => Topic::factory()->create(['name' => 'Travel']),
            'session_date' => CarbonImmutable::parse('2026-11-20 10:00:00'),
        ]);
        $question = PracticeQuestion::factory()->for($session)->create([
            'position' => 1,
            'question_text' => 'Where did you go?',
        ]);

        $review = historySitting(true, CarbonImmutable::parse('2026-11-27 20:30:00'), [
            ['kind' => FeedbackType::Question, 'identity' => (string) $question->id, 'rating' => ReviewRating::Okay],
        ]);

        $row = historyRows(historyDownload())[0];

        expect($row[0])->toBe($review->id)
            ->and($row[4])->toBe('Question')
            ->and($row[5])->toBe('Say it again')
            ->and($row[7])->toBe('Where did you go?');
    });

    it('still lists a rating whose sitting held no matching item row', function (): void {
        [, , $bankKey] = historyWord('Nature reading', 'bank', 'river edge');

        $review = Review::query()->create(['is_daily_review' => true]);
        app(RecordRating::class)->handle($review, FeedbackType::Vocabulary, $bankKey, ReviewRating::Hard);

        $row = historyRows(historyDownload())[0];

        expect($row[0])->toBe($review->id)
            ->and($row[1])->toBe('Daily review')
            ->and($row[2])->toBe('')
            ->and($row[3])->toBe('')
            ->and($row[5])->toBe('')
            ->and($row[7])->toBe('bank')
            ->and($row[8])->toBe('Hard');
    });
});

describe('the sets the learner saved', function (): void {
    it('lists each saved review with its status, kinds, membership and attempts', function (): void {
        CarbonImmutable::setTestNow('2026-12-01 09:00:00');

        $empty = CustomReview::factory()->create(['name' => 'Empty set']);
        $draft = CustomReview::factory()->draft()->create([
            'name' => 'River words',
            'description' => 'From the reading.',
            'allowed_kinds' => [FeedbackType::Vocabulary->value, FeedbackType::Phrase->value],
        ]);
        CustomReviewItem::factory()->create([
            'custom_review_id' => $draft->id,
            'kind' => FeedbackType::Vocabulary,
            'item_identity' => 'bank',
            'added_at' => CarbonImmutable::parse('2026-11-29 08:00:00'),
        ]);
        CustomReviewItem::factory()->create([
            'custom_review_id' => $draft->id,
            'kind' => FeedbackType::Phrase,
            'item_identity' => 'at dusk',
            'added_at' => CarbonImmutable::parse('2026-11-30 08:00:00'),
        ]);

        historyAttempt('Ready set', CustomReviewAttemptStatus::FinishedEarly, [
            'bank' => ['snapshot_text' => 'bank', 'meaning' => 'river edge'],
        ]);

        $response = historyDownload();

        expect(ExportFileReader::header($response, 'Custom reviews'))->toBe([
            'Name', 'Description', 'Status', 'Allowed kinds', 'Items', 'Attempts', 'Created on', 'Part',
        ])
            ->and(ExportFileReader::rows($response, 'Custom reviews'))
            ->toBe([
                [$empty->name, '', 'Empty', 'All kinds', 0, 0, '2026-12-01', ''],
                [$draft->name, 'From the reading.', 'Draft', 'Vocabulary, Phrase', 2, 0, '2026-12-01', ''],
                ['Ready set', '', 'Finished', 'All kinds', 1, 1, '2026-12-01', ''],
            ])
            ->and(ExportFileReader::header($response, 'Custom review items'))->toBe([
                'Review', 'Kind', 'Study item id', 'Item', 'Added on', 'Part',
            ])
            ->and(ExportFileReader::rows($response, 'Custom review items'))
            ->toBe([
                ['River words', 'Vocabulary', 'bank', '', '2026-11-29', ''],
                ['River words', 'Phrase', 'at dusk', '', '2026-11-30', ''],
                ['Ready set', 'Vocabulary', 'bank', '', '2026-12-01', ''],
            ]);
    });

    it('shows the words a member has now, beside the id the learner can filter on', function (): void {
        CarbonImmutable::setTestNow('2026-12-01 09:00:00');

        [, , $bankKey] = historyWord('Nature reading', 'bank', 'river edge');

        $review = CustomReview::factory()->draft()->create(['name' => 'River words']);
        CustomReviewItem::factory()->create([
            'custom_review_id' => $review->id,
            'kind' => FeedbackType::Vocabulary,
            'item_identity' => $bankKey,
        ]);

        expect(ExportFileReader::rows(historyDownload(), 'Custom review items'))->toBe([[
            'River words', 'Vocabulary', $bankKey, 'bank', '2026-12-01', '',
        ]]);
    });
});

describe('the attempts the learner made', function (): void {
    it('carries each attempt with the snapshot it started with', function (): void {
        [, , $bankKey] = historyWord('Nature reading', 'bank', 'river edge');

        $attempt = historyAttempt('Morning words', CustomReviewAttemptStatus::Completed, [
            $bankKey => ['snapshot_text' => 'bank', 'meaning' => 'river edge', 'item' => [
                'skipped_at' => CarbonImmutable::parse('2026-11-28 19:06:00'),
            ]],
        ]);

        expect(ExportFileReader::header($response = historyDownload(), 'Custom attempts'))->toBe([
            'Review', 'Attempt', 'Status', 'Started on', 'Finished on', 'Position', 'Kind', 'Exercise',
            'Study item id', 'Item (as saved then)', 'Answer (as saved then)', 'Topic', 'Session date',
            'Deleted', 'Rating', 'Rated on', 'Skipped on', 'Part',
        ])
            ->and(ExportFileReader::rows($response, 'Custom attempts'))->toBe([[
                'Morning words',
                $attempt->number,
                'Completed',
                '2026-11-28',
                '2026-11-28',
                1,
                'Vocabulary',
                'Flashcards',
                $bankKey,
                'bank',
                'river edge',
                'Nature reading',
                '',
                '',
                '',
                '',
                '2026-11-28',
                '',
            ]]);
    });

    it('keeps the snapshot the attempt started with after the source was edited', function (): void {
        [, $entry, $bankKey] = historyWord('Nature reading', 'bank', 'river edge');

        historyAttempt('Morning words', CustomReviewAttemptStatus::Completed, [
            $bankKey => ['snapshot_text' => 'bank', 'meaning' => 'river edge'],
        ]);

        // The learner fixes the meaning after the attempt. What the attempt
        // showed stays what the attempt showed.
        $entry->forceFill(['correction_text' => 'the money side'])->save();

        $row = ExportFileReader::rows(historyDownload(), 'Custom attempts')[0];

        expect($row[9])->toBe('bank')
            ->and($row[10])->toBe('river edge')
            ->and(ExportFileReader::rows(historyDownload(), 'Custom review items')[0][3])
            ->toBe('bank');
    });

    it('keeps the Deleted indication for an item whose source was deleted', function (): void {
        CarbonImmutable::setTestNow('2026-12-01 09:00:00');

        [$notebook, , $bankKey] = historyWord('Nature reading', 'bank', 'river edge');

        historyAttempt('Morning words', CustomReviewAttemptStatus::Completed, [
            $bankKey => ['snapshot_text' => 'bank', 'meaning' => 'river edge'],
        ]);

        // The board is gone, so the reference is swept and the history keeps
        // its own marker rather than the words of anything still on the server.
        PracticeFeedbackEntry::query()->where('notebook_id', $notebook->id)->delete();
        app(PruneCustomReviewItems::class)->handle();

        $response = historyDownload();
        $row = ExportFileReader::rows($response, 'Custom attempts')[0];

        expect($row[13])->toBe('Deleted')
            ->and($row[9])->toBe('bank')
            ->and($row[10])->toBe('river edge')
            ->and($row[8])->toBe($bankKey)
            ->and(ExportFileReader::rows($response, 'Custom reviews'))->toBe([
                ['Morning words', '', 'Empty', 'All kinds', 0, 1, '2026-12-01', ''],
            ])
            ->and(ExportFileReader::rows($response, 'Custom review items'))->toBe([]);
    });

    it('never relinks a deleted snapshot to the same spelling in another source', function (): void {
        [$gone, , $goneKey] = historyWord('Nature reading', 'bank', 'river edge');
        [, , $keptKey] = historyWord('City notes', 'bank', 'the money side');

        historyAttempt('Morning words', CustomReviewAttemptStatus::Completed, [
            $goneKey => ['snapshot_text' => 'bank', 'meaning' => 'river edge', 'topic' => 'Nature reading'],
        ]);

        PracticeFeedbackEntry::query()->where('notebook_id', $gone->id)->delete();
        app(PruneCustomReviewItems::class)->handle();

        $response = historyDownload();
        $attempts = ExportFileReader::rows($response, 'Custom attempts');

        expect($attempts)->toHaveCount(1)
            ->and($attempts[0][8])->toBe($goneKey)
            ->and($attempts[0][8])->not->toBe($keptKey)
            ->and($attempts[0][13])->toBe('Deleted')
            ->and($attempts[0][10])->toBe('river edge');
    });

    it('continues a snapshot longer than one cell across the rows below it', function (): void {
        $meaning = str_repeat('The river side, raised ground beside the water. ', 700);

        historyAttempt('Morning words', CustomReviewAttemptStatus::Completed, [
            'bank' => ['snapshot_text' => 'bank', 'meaning' => $meaning],
        ]);

        $rows = ExportFileReader::rows(historyDownload(), 'Custom attempts');

        expect($rows)->toHaveCount(2)
            ->and(mb_strlen((string) $rows[0][10]))->toBe(ExportWorkbook::MAX_CELL_CHARS)
            ->and($rows[1][10])->toBe(mb_substr($meaning, ExportWorkbook::MAX_CELL_CHARS))
            // The naming columns are written again, so a sorted file still says whose snapshot it is.
            ->and($rows[1][0])->toBe('Morning words')
            ->and($rows[1][8])->toBe('bank')
            ->and($rows[0][17])->toBe('')
            ->and($rows[1][17])->toBe('2 of 2');
    });
});

describe('the wider export still changes nothing', function (): void {
    it('writes no review, attempt or study state while exporting all data', function (): void {
        [, , $bankKey] = historyWord('Nature reading', 'bank', 'river edge');
        historySitting(true, CarbonImmutable::parse('2026-11-27 20:30:00'), [
            ['kind' => FeedbackType::Vocabulary, 'identity' => $bankKey, 'rating' => ReviewRating::Hard],
        ]);
        historyAttempt('Morning words', CustomReviewAttemptStatus::Completed, [
            $bankKey => ['snapshot_text' => 'bank', 'meaning' => 'river edge'],
        ]);

        $tables = [
            'reviews', 'review_items', 'ratings', 'review_schedules',
            'review_suggestion_declines', 'collection_item_marks', 'custom_reviews',
            'custom_review_items', 'custom_review_attempts', 'custom_review_attempt_items',
            'notebooks', 'practice_feedback_entries',
        ];

        $before = [];

        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()
                ->map(fn (object $row): string => (string) json_encode($row))->all();
        }

        historyDownload();

        foreach ($tables as $table) {
            expect($before[$table])->toBe(
                DB::table($table)->orderBy('id')->get()
                    ->map(fn (object $row): string => (string) json_encode($row))->all(),
            );
        }
    });

    it('adds the history sheets to the all-data file and keeps them out of sessions only', function (): void {
        [, , $bankKey] = historyWord('Nature reading', 'bank', 'river edge');
        historySitting(true, CarbonImmutable::parse('2026-11-27 20:30:00'), [
            ['kind' => FeedbackType::Vocabulary, 'identity' => $bankKey, 'rating' => ReviewRating::Hard],
        ]);
        historyAttempt('Morning words', CustomReviewAttemptStatus::Completed, [
            $bankKey => ['snapshot_text' => 'bank', 'meaning' => 'river edge'],
        ]);

        $all = historyDownload();

        expect(ExportFileReader::sheetNames($all))->toBe([
            'Export info', 'Sessions', 'Feedback', 'Notebooks', 'Notebook entries',
            'Review history', 'Custom reviews', 'Custom review items', 'Custom attempts',
        ])
            ->and(ExportFileReader::info($all)['Not included'])
            ->not->toBe('Review history and custom reviews.')
            ->and(ExportFileReader::info($all)['Ratings'])->toBe('1')
            ->and(ExportFileReader::info($all)['Custom reviews'])->toBe('1')
            ->and(ExportFileReader::info($all)['Custom review attempts'])->toBe('1');

        $sessionsOnly = test()->post(route('settings.export.download'), ['scope' => 'sessions_only'])->assertOk();

        expect(ExportFileReader::sheetNames($sessionsOnly))
            ->toBe(['Export info', 'Sessions', 'Feedback'])
            ->and(ExportFileReader::info($sessionsOnly)['Not included'])
            ->toBe('Notebooks and the study state saved on them. Review history and custom reviews.')
            ->and(ExportFileReader::text($sessionsOnly))->not->toContain('Morning words');
    });
});
