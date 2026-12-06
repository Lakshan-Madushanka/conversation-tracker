<?php

declare(strict_types=1);

use App\Enums\FeedbackType;
use App\Models\PracticeSession;
use App\Models\Rating;
use App\Models\Topic;
use App\Support\CurrentLearner;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Insert a large history in bulk so the measurement is about the read path,
 * not factory overhead. Every session is finished with one completed
 * conversation; every ordinary sitting holds one rating.
 */
function progressScaleHistory(int $count): void
{
    $learnerId = CurrentLearner::requireId();
    $topicId = Topic::factory()->create()->id;
    $sessionId = (int) (DB::table('practice_sessions')->max('id') ?? 0) + 1;
    $questionId = (int) (DB::table('practice_questions')->max('id') ?? 0) + 1;
    $reviewId = (int) (DB::table('reviews')->max('id') ?? 0) + 1;

    $sessions = [];
    $questions = [];
    $reviews = [];
    $ratings = [];

    for ($index = 0; $index < $count; $index++) {
        $moment = CarbonImmutable::parse('2026-11-30 12:00:00')
            ->subDays($index % 60)
            ->setTime(9, 0)
            ->toDateTimeString();

        $identity = 'scale-'.$index;

        $sessions[] = [
            'id' => $sessionId,
            'user_id' => $learnerId,
            'topic_id' => $topicId,
            'status' => PracticeSession::STATUS_FINISHED,
            'version' => 1,
            'session_date' => $moment,
            'created_at' => $moment,
            'updated_at' => $moment,
            'finished_at' => $moment,
        ];

        $questions[] = [
            'id' => $questionId,
            'practice_session_id' => $sessionId,
            'position' => 1,
            'question_html' => '<p>Question '.$index.'?</p>',
            'question_text' => 'Question '.$index.'?',
            'answer_html' => '<p>Answer '.$index.'.</p>',
            'answer_text' => 'Answer '.$index.'.',
            'completed_at' => $moment,
            'created_at' => $moment,
            'updated_at' => $moment,
        ];

        $reviews[] = [
            'id' => $reviewId,
            'user_id' => $learnerId,
            'is_daily_review' => $index % 2,
            'created_at' => $moment,
            'updated_at' => $moment,
            'finished_at' => $moment,
        ];

        $ratings[] = [
            'review_id' => $reviewId,
            'kind' => FeedbackType::Vocabulary->value,
            'item_identity' => $identity,
            'rating' => 'okay',
            'unique_key' => Rating::keyFor($reviewId, FeedbackType::Vocabulary, $identity),
            'created_at' => $moment,
            'updated_at' => $moment,
        ];

        $sessionId++;
        $questionId++;
        $reviewId++;
    }

    foreach ([
        ['practice_sessions', $sessions],
        ['practice_questions', $questions],
        ['reviews', $reviews],
        ['ratings', $ratings],
    ] as [$table, $rows]) {
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}

/** @param callable(): mixed $request */
function progressScaleQueries(callable $request): int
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

it('keeps Progress and Home query counts within a fixed budget with a large history', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');
    progressScaleHistory(300);

    $counts = [
        'progress' => progressScaleQueries(fn (): mixed => $this->get(route('progress.index'))->assertOk()),
        'home' => progressScaleQueries(fn (): mixed => $this->get(route('home'))->assertOk()),
        'month' => progressScaleQueries(fn (): mixed => $this->get(route('home', ['month' => '2026-10']))->assertOk()),
    ];

    expect($counts['progress'])->toBeLessThan(13)
        ->and($counts['home'])->toBeLessThan(21)
        ->and($counts['month'])->toBeLessThan(21);
});

it('answers Progress and Home within a timing budget with a large history', function (): void {
    Carbon::setTestNow('2026-11-30 12:00:00');
    progressScaleHistory(300);

    $started = microtime(true);
    $this->get(route('progress.index'))->assertOk();
    $this->get(route('home'))->assertOk();
    $this->get(route('home', ['month' => '2026-10']))->assertOk();
    $elapsed = microtime(true) - $started;

    expect($elapsed)->toBeLessThan(2.0);
});
