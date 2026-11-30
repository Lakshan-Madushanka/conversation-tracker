<?php

declare(strict_types=1);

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
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * A complete conversation at the given moment, inside a finished, unfinished
 * or archived session.
 */
function dailyActivityConversation(
    string $completedAt,
    bool $finished = true,
    bool $archived = false,
): PracticeQuestion {
    $factory = match (true) {
        $archived => PracticeSession::factory()->archived(),
        $finished => PracticeSession::factory()->finished(),
        default => PracticeSession::factory(),
    };

    $moment = Carbon::parse($completedAt);

    $session = $factory->create([
        'created_at' => $moment,
        'finished_at' => $finished ? $moment : null,
        'updated_at' => $moment,
    ]);

    return PracticeQuestion::factory()->for($session)->create([
        'position' => 1,
        'completed_at' => $moment,
    ]);
}

/**
 * An ordinary review sitting, with its ratings stored on the review. A saved
 * custom review is never created here; it lives on its own tables.
 */
function dailyActivityReview(
    string $finishedAt,
    bool $finished = true,
    bool $daily = false,
    bool $quick = false,
    int $ratings = 1,
): Review {
    $moment = Carbon::parse($finishedAt);

    $review = new Review;
    $review->created_at = $moment;
    $review->updated_at = $moment;
    $review->is_daily_review = $daily;
    $review->is_custom_review = $quick;

    if ($finished) {
        $review->finished_at = $moment;
    }

    $review->save();

    for ($position = 1; $position <= $ratings; $position++) {
        $identity = 'daily-activity-item-'.$review->id.'-'.$position;

        $review->ratings()->create([
            'kind' => FeedbackType::Vocabulary,
            'item_identity' => $identity,
            'rating' => ReviewRating::Okay,
            'unique_key' => Rating::keyFor($review->id, FeedbackType::Vocabulary, $identity),
        ]);
    }

    return $review;
}

/** A saved custom-review attempt, which must never reach the card. */
function dailyActivityCustomAttempt(string $finishedAt, int $items = 3): CustomReviewAttempt
{
    $moment = Carbon::parse($finishedAt);

    $attempt = CustomReviewAttempt::factory()->completed()->create([
        'started_at' => $moment,
        'finished_at' => $moment,
    ]);

    for ($position = 1; $position <= $items; $position++) {
        CustomReviewAttemptItem::factory()->rated()->create([
            'custom_review_attempt_id' => $attempt->id,
            'position' => $position,
        ]);
    }

    return $attempt;
}

it('shows the learner current month by default', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('Home')
            ->where('dailyActivity.month.key', '2026-11')
            ->where('dailyActivity.month.label', 'November 2026')
            ->where('dailyActivity.month.year', 2026)
            ->where('dailyActivity.month.month', 11)
            ->where('dailyActivity.month.is_current', true)
            ->where('dailyActivity.current_month', '2026-11')
            ->where('dailyActivity.previous_month', '2026-10')
            ->where('dailyActivity.next_month', null)
            ->count('dailyActivity.days', 30)
            ->where('dailyActivity.days.0.key', '2026-11-01')
            ->where('dailyActivity.days.29.key', '2026-11-30')
            ->where('dailyActivity.totals.conversations_completed', 0)
            ->where('dailyActivity.totals.reviews_finished', 0)
            ->where('dailyActivity.has_activity', false));
});

it('counts conversations inside finished, unfinished and archived sessions', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    dailyActivityConversation('2026-11-03 09:00:00');
    dailyActivityConversation('2026-11-04 09:00:00', finished: false);
    dailyActivityConversation('2026-11-05 09:00:00', archived: true);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.days.2.conversations_completed', 1)
            ->where('dailyActivity.days.3.conversations_completed', 1)
            ->where('dailyActivity.days.4.conversations_completed', 1)
            ->where('dailyActivity.totals.conversations_completed', 3)
            ->where('dailyActivity.has_activity', true));
});

it('shows several conversations on one day in full while the day counts once as practice', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    dailyActivityConversation('2026-11-05 08:00:00');
    dailyActivityConversation('2026-11-05 18:00:00');

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.days.4.conversations_completed', 2)
            ->where('dailyActivity.totals.conversations_completed', 2)
            ->where('progress.practice_days', 1));
});

it('keeps a completed conversation on the day it was first completed after an edit', function (): void {
    Carbon::setTestNow('2026-11-10 09:00:00');

    $session = PracticeSession::factory()->create();
    $question = PracticeQuestion::factory()->for($session)->create([
        'position' => 1,
        'completed_at' => Carbon::parse('2026-11-04 09:00:00'),
    ]);

    Carbon::setTestNow('2026-11-12 09:00:00');

    $this->actingAs(User::factory()->create())
        ->put(route('sessions.update', $session), [
            'topic' => 'Travel',
            'questions' => [[
                'question_html' => '<p>Where did you go?</p>',
                'answer_html' => '<p>I went to the market with my brother.</p>',
                'feedback' => [
                    'natural_version' => '<p>I ended up at the market with my brother.</p>',
                ],
            ]],
        ])
        ->assertRedirect(route('sessions.edit', $session));

    expect($question->fresh()?->completed_at?->toDateString())->toBe('2026-11-04');

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.days.3.conversations_completed', 1)
            ->where('dailyActivity.days.11.conversations_completed', 0));
});

it('never shows notebook entries in either series', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $notebook = Notebook::factory()->create();

    PracticeFeedbackEntry::factory()->create([
        'practice_question_id' => null,
        'notebook_id' => $notebook->id,
        'type' => FeedbackType::Vocabulary,
        'content_html' => '',
        'content_text' => 'bank',
        'correction_text' => 'river edge',
        'created_at' => Carbon::parse('2026-11-10 09:00:00'),
    ]);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.totals.conversations_completed', 0)
            ->where('dailyActivity.totals.reviews_finished', 0)
            ->where('dailyActivity.has_activity', false));
});

it('counts ordinary finished sittings once on the day they reached the finish screen', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    dailyActivityReview('2026-11-06 09:00:00', daily: true);
    dailyActivityReview('2026-11-06 10:00:00');
    dailyActivityReview('2026-11-07 09:00:00', quick: true);
    dailyActivityReview('2026-11-08 09:00:00', finished: false);
    dailyActivityCustomAttempt('2026-11-09 09:00:00');

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.days.5.reviews_finished', 2)
            ->where('dailyActivity.days.6.reviews_finished', 1)
            ->where('dailyActivity.days.7.reviews_finished', 0)
            ->where('dailyActivity.days.8.reviews_finished', 0)
            ->where('dailyActivity.totals.reviews_finished', 3)
            ->where('dailyActivity.has_activity', true));
});

it('stops counting a finished sitting once every rating is undone', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    dailyActivityReview('2026-11-06 09:00:00', ratings: 2);
    dailyActivityReview('2026-11-07 09:00:00', ratings: 0);

    Rating::query()->delete();

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.totals.reviews_finished', 0)
            ->where('dailyActivity.has_activity', false));
});

it('never counts a saved custom-review attempt however many items it holds', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    dailyActivityCustomAttempt('2026-11-06 09:00:00', items: 12);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.totals.conversations_completed', 0)
            ->where('dailyActivity.totals.reviews_finished', 0)
            ->where('dailyActivity.has_activity', false));
});

it('puts a moment on the learner local day near midnight and a month boundary', function (): void {
    Carbon::setTestNow('2026-12-01 12:00:00');

    dailyActivityReview('2026-11-30 23:30:00');

    $this->get(route('home', ['month' => '2026-11', 'tz' => 'Asia/Tokyo']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.totals.reviews_finished', 0));

    $this->get(route('home', ['month' => '2026-12', 'tz' => 'Asia/Tokyo']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.month.key', '2026-12')
            ->where('dailyActivity.days.0.key', '2026-12-01')
            ->where('dailyActivity.days.0.reviews_finished', 1)
            ->where('dailyActivity.totals.reviews_finished', 1));
});

it('keeps the local day right across a daylight-saving change', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    // 04:30 UTC is still the evening of 1 November in New York, one hour
    // before the clocks fall back.
    dailyActivityReview('2026-11-02 04:30:00');

    $this->get(route('home', ['month' => '2026-11', 'tz' => 'America/New_York']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.days.0.key', '2026-11-01')
            ->where('dailyActivity.days.0.reviews_finished', 1)
            ->where('dailyActivity.days.1.reviews_finished', 0));
});

it('moves one month at a time and never offers a future month', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $this->get(route('home', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.month.key', '2026-10')
            ->where('dailyActivity.month.label', 'October 2026')
            ->where('dailyActivity.month.is_current', false)
            ->where('dailyActivity.previous_month', '2026-09')
            ->where('dailyActivity.next_month', '2026-11')
            ->count('dailyActivity.days', 31)
            ->where('dailyActivity.days.0.key', '2026-10-01')
            ->where('dailyActivity.days.30.key', '2026-10-31'));

    $this->get(route('home', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.next_month', null));
});

it('shows every day of the chosen month, including quiet days', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    dailyActivityConversation('2026-11-15 09:00:00');

    $this->get(route('home', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->count('dailyActivity.days', 31)
            ->where('dailyActivity.days.0.key', '2026-10-01')
            ->where('dailyActivity.days.0.conversations_completed', 0)
            ->where('dailyActivity.days.30.key', '2026-10-31')
            ->where('dailyActivity.totals.conversations_completed', 0)
            ->where('dailyActivity.has_activity', false));
});

it('falls back to the current month when the month is unreadable or in the future', function (string $month): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $this->get(route('home', ['month' => $month]))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('dailyActivity.month.key', '2026-11')
            ->where('dailyActivity.month.is_current', true));
})->with([
    'unreadable' => 'not-a-month',
    'wrong shape' => '2026-1',
    'month out of range' => '2026-13',
    'future month' => '2026-12',
    'future year' => '2027-01',
]);

it('does not change an existing Progress measure when another month is opened', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    dailyActivityConversation('2026-11-20 09:00:00');
    dailyActivityReview('2026-11-20 10:00:00');

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('progress.practice_days', 1)
            ->where('progress.sessions', 1)
            ->where('progress.current_streak', 0));

    $this->get(route('home', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('progress.practice_days', 1)
            ->where('progress.sessions', 1)
            ->where('progress.current_streak', 0));
});

it('performs no writes when Home is opened or its month changes', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    dailyActivityConversation('2026-11-20 09:00:00');
    dailyActivityReview('2026-11-20 10:00:00');

    DB::enableQueryLog();

    $this->get(route('home'))->assertOk();
    $this->get(route('home', ['month' => '2026-10']))->assertOk();

    $writes = collect(DB::getQueryLog())
        ->filter(fn (array $query): bool => ! str_starts_with(strtolower(ltrim((string) $query['query'])), 'select'));

    expect($writes)->toBeEmpty();

    DB::disableQueryLog();
});
