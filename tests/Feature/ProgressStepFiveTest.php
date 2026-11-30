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
use App\Support\NotebookIdentity;
use App\Support\SearchText;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * A finished session holding one complete conversation and any requested
 * entries. The unique content keeps growing histories distinct.
 *
 * @param  list<FeedbackType>  $types
 */
function progressStepFiveSessionAt(string $at, array $types = [], bool $finished = true): PracticeSession
{
    $moment = Carbon::parse($at);
    $factory = $finished
        ? PracticeSession::factory()->finished()
        : PracticeSession::factory();

    $session = $factory->create([
        'created_at' => $moment,
        'finished_at' => $finished ? $moment : null,
        'updated_at' => $moment,
    ]);

    $question = PracticeQuestion::factory()->for($session)->create([
        'position' => 1,
        'completed_at' => $moment,
    ]);

    PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => FeedbackType::NaturalVersion,
        'content_html' => '<p>A more natural version.</p>',
        'content_text' => 'A more natural version.',
    ]);

    foreach ($types as $index => $type) {
        PracticeFeedbackEntry::factory()->for($question)->create([
            'type' => $type,
            'content_html' => '<p>Step five entry '.$index.'</p>',
            'content_text' => $type->value.'-'.$index.'-'.Str::uuid(),
            'correction_html' => '<p>The correction '.$index.'</p>',
            'correction_text' => 'The correction '.$index,
        ]);
    }

    return $session;
}

/** An ordinary finished sitting, counted as review activity but never as a session. */
function progressStepFiveReview(string $at, bool $quick = false, int $ratings = 1): Review
{
    $moment = Carbon::parse($at);

    $review = new Review;
    $review->created_at = $moment;
    $review->updated_at = $moment;
    $review->finished_at = $moment;
    $review->is_custom_review = $quick;
    $review->save();

    for ($position = 1; $position <= $ratings; $position++) {
        $identity = 'step-five-'.$review->id.'-'.$position;

        $review->ratings()->create([
            'kind' => FeedbackType::Vocabulary,
            'item_identity' => $identity,
            'rating' => ReviewRating::Okay,
            'unique_key' => Rating::keyFor($review->id, FeedbackType::Vocabulary, $identity),
            'created_at' => $moment,
            'updated_at' => $moment,
        ]);
    }

    return $review;
}

/** A completed saved custom attempt, which owns tables outside both pages. */
function progressStepFiveCustomAttempt(string $at, int $items = 2): CustomReviewAttempt
{
    $moment = Carbon::parse($at);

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

/**
 * The Inertia props of a page through the address the learner uses. The JSON
 * round trip gives plain arrays so shared object markers compare consistently.
 *
 * @return array<string, mixed>
 */
function progressStepFiveProps(object $test, string $url): array
{
    /** @var array{props: array<string, mixed>} $page */
    $page = $test->get($url)->assertOk()->viewData('page');

    /** @var array<string, mixed> $props */
    $props = json_decode(
        json_encode($page['props'], JSON_THROW_ON_ERROR),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    return $props;
}

/** @param callable(): mixed $request */
function progressStepFiveQueryCount(object $test, callable $request): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $request();

        return count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
}

function progressStepFiveDelete(object $test, PracticeSession $session, array $preview): void
{
    $test->deleteJson(route('sessions.deletePermanently', [
        'sessionId' => $session->id,
    ]), [
        'token' => $preview['token'],
        'tz' => 'UTC',
    ])->assertOk();
}

it('keeps Progress and Home query counts flat as the history grows', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    progressStepFiveSessionAt('2026-11-20 09:00:00', [FeedbackType::Mistake]);
    progressStepFiveReview('2026-11-20 10:00:00');

    $requests = [
        'progress' => fn (): mixed => $this->get(route('progress.index'))->assertOk(),
        'home' => fn (): mixed => $this->get(route('home'))->assertOk(),
        'month' => fn (): mixed => $this->get(route('home', ['month' => '2026-10']))->assertOk(),
    ];

    $small = [];

    foreach ($requests as $name => $request) {
        $small[$name] = progressStepFiveQueryCount($this, $request);
    }

    foreach (range(1, 20) as $index) {
        progressStepFiveSessionAt('2026-11-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT).' 09:00:00', [
            FeedbackType::Mistake,
            FeedbackType::Vocabulary,
        ]);
        progressStepFiveReview('2026-11-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT).' 10:00:00', ratings: 2);
    }

    foreach ($requests as $name => $request) {
        expect(progressStepFiveQueryCount($this, $request))->toBe($small[$name]);
    }
});

it('shows the Library warning’s promised numbers on Progress and Home after deletion', function (): void {
    Carbon::setTestNow('2026-10-26 12:00:00');

    $target = progressStepFiveSessionAt('2026-10-26 09:00:00', [
        FeedbackType::Vocabulary,
        FeedbackType::Vocabulary,
        FeedbackType::Mistake,
    ]);
    progressStepFiveSessionAt('2026-10-25 09:00:00', [FeedbackType::Vocabulary]);
    progressStepFiveSessionAt('2026-10-24 09:00:00', [FeedbackType::Phrase]);

    $preview = $this->getJson(route('sessions.deletePreview', [
        'session' => $target->id,
        'tz' => 'UTC',
    ]))->assertOk()->json();

    progressStepFiveDelete($this, $target, $preview);

    $progress = progressStepFiveProps($this, route('progress.index'));
    $home = progressStepFiveProps($this, route('home'));

    expect($progress['progress'])->toEqual($preview['progress']['after'])
        ->and($home['progress'])->toEqual($preview['progress']['after'])
        ->and($home['dailyActivity']['totals']['conversations_completed'])->toBe(2);
});

it('shows refreshed Progress and Home values through a session lifecycle', function (): void {
    Carbon::setTestNow('2026-11-10 12:00:00');

    $user = User::factory()->create();
    $session = progressStepFiveSessionAt('2026-11-10 09:00:00', finished: false);

    $this->actingAs($user)
        ->postJson(route('sessions.finish', $session))
        ->assertOk()
        ->assertJsonPath('empty', false);

    $progress = progressStepFiveProps($this, route('progress.index'));
    $home = progressStepFiveProps($this, route('home'));

    expect($progress['progress']['sessions'])->toBe(1)
        ->and($progress['progress']['practice_days'])->toBe(1)
        ->and($home['progress']['sessions'])->toBe(1)
        ->and($home['dailyActivity']['totals']['conversations_completed'])->toBe(1);

    Carbon::setTestNow('2026-11-11 12:00:00');

    $this->actingAs($user)
        ->put(route('sessions.update', $session), [
            'topic' => 'Travel',
            'questions' => [[
                'question_html' => '<p>Where did you go?</p>',
                'answer_html' => '<p>I went to the market with my brother.</p>',
                'feedback' => [
                    'natural_version' => '<p>I ended up at the market with my brother.</p>',
                    'vocabulary' => [[
                        'text' => 'market',
                        'meaning' => 'a place to buy things',
                    ]],
                ],
            ]],
        ])
        ->assertRedirect(route('sessions.edit', $session));

    expect($session->questions()->sole()->completed_at?->toDateString())->toBe('2026-11-10');

    $progress = progressStepFiveProps($this, route('progress.index'));
    $home = progressStepFiveProps($this, route('home'));

    expect($progress['progress']['words'])->toBe(1)
        ->and($progress['progress']['practice_days'])->toBe(1)
        ->and($home['dailyActivity']['days'][9]['conversations_completed'])->toBe(1)
        ->and($home['dailyActivity']['days'][10]['conversations_completed'])->toBe(0);

    $this->postJson(route('sessions.archive', $session))->assertOk();

    $archived = progressStepFiveProps($this, route('progress.index'));
    $archivedHome = progressStepFiveProps($this, route('home'));

    expect($archived['progress'])->toEqual($progress['progress'])
        ->and($archivedHome['dailyActivity'])->toEqual($home['dailyActivity']);

    $this->postJson(route('sessions.restore', $session))->assertOk();

    $restored = progressStepFiveProps($this, route('progress.index'));
    $restoredHome = progressStepFiveProps($this, route('home'));

    expect($restored['progress'])->toEqual($progress['progress'])
        ->and($restoredHome['dailyActivity'])->toEqual($home['dailyActivity']);

    $preview = $this->getJson(route('sessions.deletePreview', [
        'session' => $session->id,
        'tz' => 'UTC',
    ]))->assertOk()->json();

    progressStepFiveDelete($this, $session, $preview);

    $deleted = progressStepFiveProps($this, route('progress.index'));
    $deletedHome = progressStepFiveProps($this, route('home'));

    expect($deleted['progress']['sessions'])->toBe(0)
        ->and($deleted['progress']['words'])->toBe(0)
        ->and($deleted['progress']['practice_days'])->toBe(0)
        ->and($deletedHome['dailyActivity']['totals']['conversations_completed'])->toBe(0);
});

it('keeps notebook, review and saved custom activity separate from session totals', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $session = progressStepFiveSessionAt('2026-11-20 09:00:00');
    $question = $session->questions()->sole();

    $sessionWord = PracticeFeedbackEntry::factory()->for($question)->create([
        'type' => FeedbackType::Vocabulary,
        'content_text' => 'bank',
        'content_html' => '<p>bank</p>',
        'correction_text' => 'river edge',
        'correction_html' => '<p>river edge</p>',
    ]);

    $before = progressStepFiveProps($this, route('progress.index'))['progress'];

    $notebook = Notebook::factory()->create();
    $notebookWord = PracticeFeedbackEntry::factory()->for($notebook)->create([
        'practice_question_id' => null,
        'type' => FeedbackType::Vocabulary,
        'content_text' => 'bank',
        'content_html' => '<p>bank</p>',
        'correction_text' => 'a place for money',
        'correction_html' => '<p>a place for money</p>',
    ]);

    progressStepFiveReview('2026-11-21 10:00:00');
    progressStepFiveReview('2026-11-22 10:00:00', quick: true);
    progressStepFiveCustomAttempt('2026-11-23 10:00:00', items: 4);

    expect($notebookWord->collection_key)->toBe(NotebookIdentity::wordKey((int) $notebook->id, 'bank'))
        ->and($sessionWord->collection_key)->toBe(SearchText::normalize('bank'))
        ->and($notebookWord->collection_key)->not->toBe($sessionWord->collection_key);

    $withOtherActivity = progressStepFiveProps($this, route('progress.index'));

    expect($withOtherActivity['progress'])->toEqual($before)
        ->and($withOtherActivity['review_activity']['items_practised'])->toBe(2);

    $this->postJson(route('sessions.archive', $session))->assertOk();

    expect(progressStepFiveProps($this, route('progress.index'))['progress'])->toEqual($before);

    $this->postJson(route('sessions.restore', $session))->assertOk();

    $preview = $this->getJson(route('sessions.deletePreview', [
        'session' => $session->id,
        'tz' => 'UTC',
    ]))->assertOk()->json();

    progressStepFiveDelete($this, $session, $preview);

    $after = progressStepFiveProps($this, route('progress.index'));
    $home = progressStepFiveProps($this, route('home'));

    expect($after['progress']['sessions'])->toBe(0)
        ->and($after['progress']['practice_days'])->toBe(0)
        ->and($after['review_activity']['items_practised'])->toBe(2)
        ->and($home['dailyActivity']['totals']['conversations_completed'])->toBe(0)
        ->and($home['dailyActivity']['totals']['reviews_finished'])->toBe(2)
        ->and(PracticeFeedbackEntry::query()->whereKey($notebookWord->id)->exists())->toBeTrue();
});
