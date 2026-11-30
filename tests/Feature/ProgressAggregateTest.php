<?php

declare(strict_types=1);

use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Rating;
use App\Models\Review;
use App\Queries\ProgressAggregate;
use App\Queries\ProgressReviewActivity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * A question whose completion moment is fixed, independent of later edits.
 */
function aggregateQuestionAt(PracticeSession $session, string $completedAt): PracticeQuestion
{
    return PracticeQuestion::factory()->for($session)->create([
        'position' => $session->questions()->count() + 1,
        'question_text' => 'Question',
        'answer_text' => 'Answer',
        'completed_at' => Carbon::parse($completedAt),
    ]);
}

/**
 * @param  list<FeedbackType>  $types
 */
function aggregateSessionAt(string $at, array $types = [], bool $finished = true): PracticeSession
{
    $moment = Carbon::parse($at);
    $factory = $finished ? PracticeSession::factory()->finished() : PracticeSession::factory();

    $session = $factory->create([
        'created_at' => $moment,
        'finished_at' => $finished ? $moment : null,
        'updated_at' => $moment,
    ]);

    $question = aggregateQuestionAt($session, $at);

    foreach ($types as $type) {
        aggregateFeedback($question, $type, [
            'content_text' => 'entry '.fake()->unique()->numberBetween(1, 999999),
        ]);
    }

    return $session;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function aggregateFeedback(PracticeQuestion $question, FeedbackType $type, array $attributes = []): PracticeFeedbackEntry
{
    return PracticeFeedbackEntry::factory()->for($question)->create(array_merge([
        'type' => $type,
        'content_html' => '',
        'content_text' => '',
        'correction_html' => '',
        'correction_text' => '',
        'reason' => '',
        'example' => '',
        'example_html' => '',
    ], $attributes));
}

/**
 * An ordinary sitting with rating rows at one moment.
 *
 * @param  list<string>  $identities
 */
function aggregateReviewSitting(string $at, array $identities): Review
{
    $moment = CarbonImmutable::parse($at);

    $review = new Review;
    $review->created_at = $moment;
    $review->updated_at = $moment;
    $review->finished_at = $moment;
    $review->save();

    foreach ($identities as $identity) {
        DB::table('ratings')->insert([
            'review_id' => $review->id,
            'kind' => FeedbackType::Vocabulary->value,
            'item_identity' => $identity,
            'rating' => ReviewRating::Okay->value,
            'unique_key' => Rating::keyFor($review->id, FeedbackType::Vocabulary, $identity),
            'created_at' => $moment,
            'updated_at' => $moment,
        ]);
    }

    return $review;
}

it('aggregates session content and local practice days in the database', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    aggregateSessionAt('2026-11-28 09:00:00', [FeedbackType::Vocabulary, FeedbackType::GrammarNote]);
    aggregateSessionAt('2026-11-29 09:00:00', [FeedbackType::Phrase]);
    aggregateSessionAt('2026-11-30 09:00:00', [], finished: false);

    $numbers = app(ProgressAggregate::class)->numbers(
        'UTC',
        CarbonImmutable::parse('2026-11-30 12:00:00'),
    );

    expect($numbers->sessions)->toBe(2)
        ->and($numbers->words)->toBe(1)
        ->and($numbers->phrases)->toBe(1)
        ->and($numbers->grammarNotes)->toBe(1)
        ->and($numbers->mistakes)->toBe(0)
        ->and($numbers->practiceDays)->toBe(3)
        ->and($numbers->currentStreak)->toBe(3)
        ->and($numbers->longestStreak)->toBe(3);
});

it('counts entries whose words are kept in any stored column', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $session = aggregateSessionAt('2026-11-30 09:00:00');
    $question = aggregateQuestionAt($session, '2026-11-30 09:00:00');

    aggregateFeedback($question, FeedbackType::Vocabulary, ['correction_text' => 'a bowl of soup']);
    aggregateFeedback($question, FeedbackType::Phrase, ['example' => 'Could I have the bill?']);
    aggregateFeedback($question, FeedbackType::Mistake, ['reason' => 'because the tense changes']);
    aggregateFeedback($question, FeedbackType::GrammarNote, ['content_html' => '<p>Use the past tense.</p>']);
    aggregateFeedback($question, FeedbackType::Vocabulary);

    $numbers = app(ProgressAggregate::class)->numbers('UTC');

    expect($numbers->words)->toBe(1)
        ->and($numbers->phrases)->toBe(1)
        ->and($numbers->mistakes)->toBe(1)
        ->and($numbers->grammarNotes)->toBe(1);
});

it('groups finished session content into local weeks', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    aggregateSessionAt('2026-11-23 09:00:00', [FeedbackType::Vocabulary]);
    aggregateSessionAt('2026-11-24 09:00:00', [FeedbackType::Phrase]);
    aggregateSessionAt('2026-11-30 09:00:00', [FeedbackType::Vocabulary]);

    $snapshot = app(ProgressAggregate::class)->snapshot(
        'UTC',
        CarbonImmutable::parse('2026-11-30 12:00:00'),
    );

    expect(array_keys($snapshot['weeks']))->toBe(['2026-11-23', '2026-11-30'])
        ->and($snapshot['weeks']['2026-11-23']['sessions'])->toBe(2)
        ->and($snapshot['weeks']['2026-11-23']['words'])->toBe(1)
        ->and($snapshot['weeks']['2026-11-23']['phrases'])->toBe(1)
        ->and($snapshot['weeks']['2026-11-30']['sessions'])->toBe(1)
        ->and($snapshot['weeks']['2026-11-30']['words'])->toBe(1)
        ->and($snapshot['numbers']->sessions)->toBe(3);
});

it('leaves excluded sessions out of both totals and weeks', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $keep = aggregateSessionAt('2026-11-30 09:00:00', [FeedbackType::Vocabulary]);
    $remove = aggregateSessionAt('2026-11-30 10:00:00', [FeedbackType::Vocabulary]);

    $numbers = app(ProgressAggregate::class)->numbers('UTC', exceptIds: [$remove->id]);
    $weeks = app(ProgressAggregate::class)->weeklyContent('UTC', [$remove->id]);

    expect($numbers->sessions)->toBe(1)
        ->and($numbers->words)->toBe(1)
        ->and($weeks['2026-11-30']['sessions'])->toBe(1)
        ->and($weeks['2026-11-30']['words'])->toBe(1)
        ->and($keep->id)->not->toBe($remove->id);
});

it('counts review items and local review days without loading every rating', function (): void {
    aggregateReviewSitting('2026-11-29 15:10:00', ['one', 'two']);
    aggregateReviewSitting('2026-11-29 15:40:00', ['one', 'three']);
    aggregateReviewSitting('2026-11-30 15:10:00', ['four']);

    $activity = app(ProgressReviewActivity::class)->read('Asia/Tokyo');

    expect($activity)->toBe([
        'items_practised' => 5,
        'review_days' => 2,
        'reviews_finished' => 3,
    ]);
});
