<?php

declare(strict_types=1);

use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Rating;
use App\Models\Review;
use App\Models\Topic;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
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
function progressIsolationLearners(): array
{
    $a = User::factory()->premium()->create();
    $b = User::factory()->premium()->create();

    test()->actingAs($a);

    return ['a' => $a, 'b' => $b];
}

/** A finished session at the given moment, owned by the current learner. */
function progressIsolationSession(string $at): PracticeSession
{
    $moment = CarbonImmutable::parse($at);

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

/** One saved entry on the session's only complete conversation. */
function progressIsolationEntry(
    PracticeSession $session,
    FeedbackType $type,
    string $text,
    string $correction = 'a meaning',
): PracticeFeedbackEntry {
    $question = $session->questions()->first();

    if (! $question instanceof PracticeQuestion) {
        $question = PracticeQuestion::factory()->for($session)->create([
            'position' => 1,
            'completed_at' => $session->session_date,
        ]);
    }

    return PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => $type,
        'content_html' => '',
        'content_text' => $text,
        'correction_html' => '',
        'correction_text' => $correction,
        'reason' => '',
        'example' => '',
        'example_html' => [],
    ]);
}

/** A finished sitting holding the given ratings, owned by the current learner. */
function progressIsolationSitting(array $ratings, string $at): Review
{
    $moment = CarbonImmutable::parse($at);

    $review = new Review;
    $review->created_at = $moment;
    $review->updated_at = $moment;
    $review->finished_at = $moment;
    $review->is_daily_review = true;
    $review->save();

    foreach (array_values(array_keys($ratings)) as $position => $identity) {
        $review->items()->create([
            'position' => $position + 1,
            'kind' => FeedbackType::Vocabulary->value,
            'item_identity' => $identity,
        ]);
    }

    foreach ($ratings as $identity => $rating) {
        DB::table('ratings')->insert([
            'review_id' => $review->id,
            'kind' => FeedbackType::Vocabulary->value,
            'item_identity' => $identity,
            'rating' => $rating->value,
            'unique_key' => Rating::keyFor($review->id, FeedbackType::Vocabulary, $identity),
            'created_at' => $moment,
            'updated_at' => $moment,
        ]);
    }

    return $review;
}

it('counts only the signed-in learner sessions, words, days and mistakes', function (): void {
    Carbon::setTestNow('2026-12-07 12:00:00');
    ['a' => $a, 'b' => $b] = progressIsolationLearners();

    $aSession = progressIsolationSession('2026-12-06 09:00:00');
    progressIsolationEntry($aSession, FeedbackType::Vocabulary, 'soup');
    progressIsolationEntry($aSession, FeedbackType::Mistake, 'I go', 'I went');

    $this->actingAs($b);
    $bSession = progressIsolationSession('2026-12-05 09:00:00');
    progressIsolationEntry($bSession, FeedbackType::Vocabulary, 'ghost');
    progressIsolationEntry($bSession, FeedbackType::Mistake, 'I has', 'I have');

    $this->actingAs($a);

    $this->get(route('progress.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('progress/Index')
            ->where('progress.sessions', 1)
            ->where('progress.words', 1)
            ->where('progress.mistakes', 1)
            ->where('progress.practice_days', 1)
            ->has('mistakes.series', 1)
            ->where('mistakes.series.0.said', 'I go')
            ->where('mistakes.series.0.correction', 'I went'));
});

it('counts only the signed-in learner review activity', function (): void {
    Carbon::setTestNow('2026-12-07 12:00:00');
    ['a' => $a, 'b' => $b] = progressIsolationLearners();

    progressIsolationSitting([
        'soup' => ReviewRating::Easy,
        'tea' => ReviewRating::Okay,
    ], '2026-12-06 09:00:00');

    $this->actingAs($b);
    progressIsolationSitting(['ghost' => ReviewRating::Easy], '2026-12-05 09:00:00');

    $this->actingAs($a);

    $this->get(route('progress.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('review_activity.items_practised', 2)
            ->where('review_activity.review_days', 1)
            ->where('review_activity.reviews_finished', 1));
});

it('counts only the signed-in learner daily activity', function (): void {
    Carbon::setTestNow('2026-12-07 12:00:00');
    ['a' => $a, 'b' => $b] = progressIsolationLearners();

    $aSession = progressIsolationSession('2026-12-06 09:00:00');
    progressIsolationEntry($aSession, FeedbackType::Vocabulary, 'soup');
    progressIsolationSitting(['soup' => ReviewRating::Easy], '2026-12-06 10:00:00');

    $this->actingAs($b);
    $bSession = progressIsolationSession('2026-12-05 09:00:00');
    progressIsolationEntry($bSession, FeedbackType::Vocabulary, 'ghost');
    progressIsolationSitting(['ghost' => ReviewRating::Easy], '2026-12-05 10:00:00');

    $this->actingAs($a);

    $this->get(route('home', ['month' => '2026-12']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('Home')
            ->where('dailyActivity.totals.conversations_completed', 1)
            ->where('dailyActivity.totals.reviews_finished', 1));
});
