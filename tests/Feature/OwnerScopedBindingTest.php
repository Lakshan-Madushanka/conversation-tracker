<?php

declare(strict_types=1);

use App\Models\CustomReview;
use App\Models\Notebook;
use App\Models\PracticeSession;
use App\Models\Review;
use App\Models\Topic;
use App\Models\User;

/**
 * One learner's rows, reached by their real ids.
 *
 * @return array{topic: Topic, session: PracticeSession, notebook: Notebook, review: Review, customReview: CustomReview}
 */
function bindingRowsFor(User $learner): array
{
    test()->actingAs($learner);

    $topic = Topic::factory()->create(['name' => 'Travel plans']);
    $session = PracticeSession::factory()->for($topic)->finished()->create();
    $notebook = Notebook::factory()->for($topic)->create(['name' => 'Weekend plans']);

    /** @var Review $review */
    $review = Review::query()->create([
        'is_daily_review' => true,
        'is_custom_review' => false,
        'completed_on' => now()->toDateString(),
        'finished_at' => now(),
    ]);

    $customReview = CustomReview::factory()->create(['name' => 'Weekend set']);

    return ['topic' => $topic, 'session' => $session, 'notebook' => $notebook, 'review' => $review, 'customReview' => $customReview];
}

it('answers 404 on every bound route when another learner guesses an id', function (): void {
    $owner = User::factory()->premium()->create();
    $rows = bindingRowsFor($owner);

    $intruder = User::factory()->premium()->create();
    $this->actingAs($intruder);

    $this->get(route('sessions.show', $rows['session']))->assertNotFound();
    $this->get(route('notebooks.show', $rows['notebook']))->assertNotFound();
    $this->get(route('review.results', $rows['review']))->assertNotFound();
    $this->get(route('customReviews.show', $rows['customReview']))->assertNotFound();
    $this->put(route('topics.update', $rows['topic']), ['name' => 'Stolen topic'])->assertNotFound();
    $this->delete(route('topics.destroy', $rows['topic']))->assertNotFound();

    expect($rows['topic']->fresh()?->name)->toBe('Travel plans');
});

it('opens the same routes for the learner who owns the rows', function (): void {
    $owner = User::factory()->premium()->create();
    $rows = bindingRowsFor($owner);

    $this->get(route('sessions.show', $rows['session']))->assertOk();
    $this->get(route('notebooks.show', $rows['notebook']))->assertOk();
    $this->get(route('review.results', $rows['review']))->assertOk();
    $this->get(route('customReviews.show', $rows['customReview']))->assertOk();
    $this->put(route('topics.update', $rows['topic']), ['name' => 'Renamed topic'])->assertOk();

    expect($rows['topic']->fresh()?->name)->toBe('Renamed topic');
});
