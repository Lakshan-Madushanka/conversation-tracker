<?php

declare(strict_types=1);

use App\Actions\Reviews\RecordRating;
use App\Actions\Reviews\UndoRating;
use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Models\CustomReviewAttempt;
use App\Models\CustomReviewAttemptItem;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Rating;
use App\Models\Review;
use App\Models\ReviewSchedule;
use App\Models\Topic;
use App\Support\NotebookIdentity;
use App\Support\SearchText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * An ordinary review sitting holding the given ratings, recorded at one moment.
 *
 * @param  list<array{identity: string, kind?: FeedbackType, rating?: ReviewRating}>  $items
 */
function reviewActivitySitting(
    string $at,
    array $items,
    bool $daily = false,
    bool $custom = false,
    bool $finished = true,
): Review {
    $moment = CarbonImmutable::parse($at);

    $review = new Review;
    $review->created_at = $moment;
    $review->updated_at = $moment;
    $review->is_daily_review = $daily;
    $review->is_custom_review = $custom;

    if ($finished) {
        $review->finished_at = $moment;
    }

    $review->save();

    foreach ($items as $position => $item) {
        $kind = $item['kind'] ?? FeedbackType::Vocabulary;
        $rating = $item['rating'] ?? ReviewRating::Okay;

        $review->items()->create([
            'position' => $position + 1,
            'kind' => $kind->value,
            'item_identity' => $item['identity'],
        ]);

        DB::table('ratings')->insert([
            'review_id' => $review->id,
            'kind' => $kind->value,
            'item_identity' => $item['identity'],
            'rating' => $rating->value,
            'unique_key' => Rating::keyFor($review->id, $kind, $item['identity']),
            'created_at' => $moment,
            'updated_at' => $moment,
        ]);
    }

    return $review;
}

it('shows items practised, review days and finished reviews as all-time totals', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');

    reviewActivitySitting('2026-11-20 09:00:00', [
        ['identity' => 'bank'],
        ['identity' => 'reluctant'],
    ]);

    reviewActivitySitting('2026-11-24 09:00:00', [
        ['identity' => 'bank'],
    ]);

    $this->get(route('progress.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 3)
            ->where('review_activity.review_days', 2)
            ->where('review_activity.reviews_finished', 2));
});

it('counts a Review a bit more sitting under the same measures as a daily review', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');

    reviewActivitySitting('2026-11-24 09:00:00', [['identity' => 'bank']], daily: true);
    reviewActivitySitting('2026-11-24 10:00:00', [['identity' => 'reluctant']]);

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 2)
            ->where('review_activity.review_days', 1)
            ->where('review_activity.reviews_finished', 2));
});

it('counts a Quick sitting even though the review feature marks it custom', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');

    reviewActivitySitting('2026-11-24 09:00:00', [['identity' => 'bank']], custom: true);

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 1)
            ->where('review_activity.review_days', 1)
            ->where('review_activity.reviews_finished', 1));
});

it('keeps a notebook word and a same-spelling session word as separate items', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');

    $notebook = Notebook::factory()->create();

    reviewActivitySitting('2026-11-24 09:00:00', [
        ['identity' => NotebookIdentity::wordKey($notebook->id, 'bank')],
    ]);

    reviewActivitySitting('2026-11-24 10:00:00', [
        ['identity' => SearchText::normalize('bank')],
    ]);

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 2)
            ->where('review_activity.review_days', 1)
            ->where('review_activity.reviews_finished', 2));
});

it('never counts a saved custom-review attempt', function (): void {
    $attempt = CustomReviewAttempt::factory()->completed()->create();

    CustomReviewAttemptItem::factory()->rated()->create([
        'custom_review_attempt_id' => $attempt->id,
    ]);

    $this->get(route('progress.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 0)
            ->where('review_activity.review_days', 0)
            ->where('review_activity.reviews_finished', 0));
});

it('counts a sitting left part-way without counting it as finished', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');

    reviewActivitySitting('2026-11-24 09:00:00', [['identity' => 'bank']], finished: false);

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 1)
            ->where('review_activity.review_days', 1)
            ->where('review_activity.reviews_finished', 0));
});

it('counts an item once per sitting and again in another sitting', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');

    $first = new Review;
    $first->save();

    $recordRating = app(RecordRating::class);
    $recordRating->handle($first, FeedbackType::Vocabulary, 'bank', ReviewRating::Easy);
    $recordRating->handle($first, FeedbackType::Vocabulary, 'bank', ReviewRating::Okay);

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 1));

    $second = new Review;
    $second->save();

    $recordRating->handle($second, FeedbackType::Vocabulary, 'bank', ReviewRating::Hard);

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 2)
            ->where('review_activity.review_days', 1)
            ->where('review_activity.reviews_finished', 0));
});

it('keeps the latest rating and the first day when an item is rated again in one sitting', function (): void {
    Carbon::setTestNow('2026-11-24 09:00:00');

    $review = new Review;
    $review->save();

    $recordRating = app(RecordRating::class);
    $recordRating->handle($review, FeedbackType::Vocabulary, 'bank', ReviewRating::Easy);

    Carbon::setTestNow('2026-11-25 10:00:00');
    $recordRating->handle($review, FeedbackType::Vocabulary, 'bank', ReviewRating::Hard);

    $rating = Rating::query()->sole();
    $schedule = ReviewSchedule::query()->sole();

    expect($rating->rating)->toBe(ReviewRating::Hard)
        ->and($rating->created_at?->toDateString())->toBe('2026-11-24')
        ->and($schedule->last_rating)->toBe(ReviewRating::Hard)
        ->and($schedule->rated_count)->toBe(1)
        ->and($schedule->due_on->toDateString())->toBe('2026-11-25');

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 1)
            ->where('review_activity.review_days', 1));
});

it('removes an undone rating and stops counting the sitting once its ratings are gone', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');

    $review = reviewActivitySitting('2026-11-24 09:00:00', [
        ['identity' => 'bank'],
        ['identity' => 'reluctant'],
    ]);

    $undoRating = app(UndoRating::class);
    $undoRating->handle($review, FeedbackType::Vocabulary, 'bank');

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 1)
            ->where('review_activity.review_days', 1)
            ->where('review_activity.reviews_finished', 1));

    $undoRating->handle($review, FeedbackType::Vocabulary, 'reluctant');

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 0)
            ->where('review_activity.review_days', 0)
            ->where('review_activity.reviews_finished', 0));
});

it('uses the learner timezone to decide review days', function (): void {
    Carbon::setTestNow('2026-11-26 12:00:00');

    reviewActivitySitting('2026-11-24 23:30:00', [['identity' => 'bank']]);
    reviewActivitySitting('2026-11-25 00:30:00', [['identity' => 'reluctant']]);

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.review_days', 2));

    $this->get(route('progress.index', ['tz' => 'Pacific/Auckland']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 2)
            ->where('review_activity.review_days', 1));
});

it('keeps review activity when a source session or notebook is deleted', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');

    $session = PracticeSession::factory()->finished()->for(Topic::factory())->create();
    $notebook = Notebook::factory()->create();

    reviewActivitySitting('2026-11-24 09:00:00', [
        ['identity' => SearchText::normalize('bank')],
        ['identity' => NotebookIdentity::wordKey($notebook->id, 'bank')],
    ], daily: true);

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 2)
            ->where('review_activity.review_days', 1)
            ->where('review_activity.reviews_finished', 1));

    $session->delete();
    $notebook->delete();

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 2)
            ->where('review_activity.review_days', 1)
            ->where('review_activity.reviews_finished', 1));
});

it('leaves session-derived progress unchanged when a review is completed', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');

    $moment = CarbonImmutable::parse('2026-11-24 09:00:00');

    $session = PracticeSession::factory()
        ->finished()
        ->for(Topic::factory())
        ->create([
            'created_at' => $moment,
            'finished_at' => $moment,
        ]);

    $question = PracticeQuestion::factory()->for($session)->create([
        'completed_at' => $moment,
    ]);

    PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => FeedbackType::Vocabulary,
        'content_text' => 'bank',
        'correction_text' => 'river edge',
    ]);

    reviewActivitySitting('2026-11-24 10:00:00', [['identity' => 'bank']]);

    $this->get(route('progress.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('progress.sessions', 1)
            ->where('progress.words', 1)
            ->where('progress.practice_days', 1)
            ->where('progress.current_streak', 1)
            ->where('review_activity.items_practised', 1)
            ->where('review_activity.reviews_finished', 1));
});

it('reports an empty review-activity payload when there is no sitting history', function (): void {
    $this->get(route('progress.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 0)
            ->where('review_activity.review_days', 0)
            ->where('review_activity.reviews_finished', 0));
});
