<?php

declare(strict_types=1);

use App\Actions\Collections\SaveItemMark;
use App\Enums\CollectionItemStatus;
use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Models\CustomReview;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Rating;
use App\Models\Review;
use App\Models\ReviewSchedule;
use App\Models\Topic;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Two learners. Learner A is signed in; B's rows are written while B is signed
 * in, because the owner-aware models and factories stamp the current learner.
 *
 * @return array{a: User, b: User}
 */
function reviewIsolationLearners(): array
{
    $a = User::factory()->premium()->create();
    $b = User::factory()->premium()->create();

    test()->actingAs($a);

    return ['a' => $a, 'b' => $b];
}

/** A finished session the learner can study from. */
function reviewIsolationSession(?string $at = null): PracticeSession
{
    $moment = $at === null ? CarbonImmutable::now() : CarbonImmutable::parse($at);

    return PracticeSession::factory()
        ->finished()
        ->for(Topic::factory()->create())
        ->create([
            'created_at' => $moment,
            'updated_at' => $moment,
            'finished_at' => $moment,
            'session_date' => $moment,
        ]);
}

/** One saved entry on a session, the way the editor writes it. */
function reviewIsolationRow(
    PracticeSession $session,
    string $text,
    FeedbackType $type = FeedbackType::Vocabulary,
    string $meaning = 'a meaning',
): PracticeFeedbackEntry {
    $question = PracticeQuestion::factory()->for($session)->create([
        'position' => $session->questions()->count() + 1,
    ]);

    return PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => $type,
        'content_html' => $text,
        'content_text' => $text,
        'correction_html' => $meaning,
        'correction_text' => $meaning,
        'reason' => '',
        'example' => '',
        'example_html' => [],
        'position' => 0,
        'is_split' => true,
        'client_id' => (string) Str::uuid(),
    ]);
}

/** A sitting holding the given item identities, owned by the current learner. */
function reviewIsolationReview(
    array $identities,
    string $at,
    bool $finished = false,
    bool $daily = false,
    bool $custom = false,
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

    foreach (array_values($identities) as $position => $identity) {
        $review->items()->create([
            'position' => $position + 1,
            'kind' => FeedbackType::Vocabulary->value,
            'item_identity' => $identity,
        ]);
    }

    return $review;
}

/** One rating on a sitting, stored the way the review screen stores it. */
function reviewIsolationRate(
    Review $review,
    string $identity,
    ReviewRating $rating,
    string $at,
    FeedbackType $kind = FeedbackType::Vocabulary,
): void {
    $moment = CarbonImmutable::parse($at);

    DB::table('ratings')->insert([
        'review_id' => $review->id,
        'kind' => $kind->value,
        'item_identity' => $identity,
        'rating' => $rating->value,
        'unique_key' => Rating::keyFor($review->id, $kind, $identity),
        'created_at' => $moment,
        'updated_at' => $moment,
    ]);
}

/** A finished sitting with its ratings, owned by the current learner. */
function reviewIsolationRatedSitting(
    array $ratings,
    string $at,
    bool $daily = false,
): Review {
    $review = reviewIsolationReview(array_keys($ratings), $at, finished: true, daily: $daily);

    foreach ($ratings as $identity => $rating) {
        reviewIsolationRate($review, $identity, $rating, $at);
    }

    return $review;
}

it('hides another learner schedules, marks and notes from Review Home', function (): void {
    Carbon::setTestNow('2026-12-07 09:00:00');
    ['a' => $a, 'b' => $b] = reviewIsolationLearners();

    // A has two words: one B rated into the future, one B marked as Learned.
    $aSession = reviewIsolationSession();
    reviewIsolationRow($aSession, 'soup');
    reviewIsolationRow($aSession, 'tea');

    $this->actingAs($b);

    ReviewSchedule::query()->create([
        'kind' => FeedbackType::Vocabulary,
        'item_identity' => 'soup',
        'due_on' => '2026-12-20',
        'last_rated_on' => '2026-12-06',
        'last_rating' => ReviewRating::Easy,
        'rated_count' => 3,
        'easy_run' => 3,
    ]);

    app(SaveItemMark::class)->handle(
        FeedbackType::Vocabulary,
        'tea',
        false,
        CollectionItemStatus::Learned,
    );

    // A grammar note with nothing to blank, which only B saved.
    reviewIsolationRow(reviewIsolationSession(), 'Use the past simple here.', FeedbackType::GrammarNote, '');

    $this->actingAs($a);

    $this->get(route('review.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('review/Index')
            ->where('todayReview.state', 'suggest')
            ->where('todayReview.count', 2)
            ->where('grammarNotesTip.count', 0)
            ->where('waitingForFix.vocabulary', 0)
            ->where('recentReviews', []));
});

it('never lets another learner ratings earn a status suggestion', function (): void {
    Carbon::setTestNow('2026-12-07 09:00:00');
    ['a' => $a, 'b' => $b] = reviewIsolationLearners();

    $session = reviewIsolationSession();
    reviewIsolationRow($session, 'soup');

    // Two Easy ratings on the same identity, made by B on earlier days.
    $this->actingAs($b);
    reviewIsolationRatedSitting(['soup' => ReviewRating::Easy], '2026-09-01 09:00:00');
    reviewIsolationRatedSitting(['soup' => ReviewRating::Easy], '2026-10-01 09:00:00');

    // A rates the word Easy once, which is not yet a run of three.
    $this->actingAs($a);
    $review = reviewIsolationReview(['soup'], '2026-12-07 09:00:00', daily: true);

    $this->post(route('review.rate', ['review' => $review->id]), [
        'kind' => FeedbackType::Vocabulary->value,
        'item_identity' => 'soup',
        'rating' => ReviewRating::Easy->value,
    ])->assertRedirect();

    $this->get(route('review.session', ['review' => $review->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('review/Session')
            ->where('suggestions', []));
});

it('cannot open another learner review through the session address', function (): void {
    ['a' => $a, 'b' => $b] = reviewIsolationLearners();

    $this->actingAs($b);
    $review = reviewIsolationRatedSitting(['ghost' => ReviewRating::Okay], '2026-12-01 09:00:00');

    $this->actingAs($a);

    $this->get(route('review.session', ['review' => $review->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('review/Session')
            ->where('notFound', true));
});

it('lists only the signed-in learner recent reviews', function (): void {
    ['a' => $a, 'b' => $b] = reviewIsolationLearners();

    $mine = reviewIsolationRatedSitting(['soup' => ReviewRating::Easy], '2026-12-01 09:00:00', daily: true);

    $this->actingAs($b);
    reviewIsolationRatedSitting(['ghost' => ReviewRating::Easy], '2026-12-02 09:00:00', daily: true);

    $this->actingAs($a);

    $this->get(route('review.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('recentReviews', 1)
            ->where('recentReviews.0.id', $mine->id));
});

it('does not mark items against another learner unfinished review', function (): void {
    ['a' => $a, 'b' => $b] = reviewIsolationLearners();

    $this->actingAs($b);
    CustomReview::factory()->create(['name' => 'B review']);

    $this->actingAs($a);

    $this->get(route('collections.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('collections/Index')
            ->where('review_target', null));
});
