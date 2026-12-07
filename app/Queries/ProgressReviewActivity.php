<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Review;
use App\Support\CurrentLearner;
use App\Support\LearnerCalendar;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The review practice the learner has actually done, all time.
 *
 * Every ordinary sitting — the daily suggestion, Review a bit more and Quick
 * review — lives in `reviews` with its ratings in `ratings`. Saved custom
 * reviews keep their ratings on their own attempt rows, so reading these two
 * tables can never count a custom attempt.
 *
 * An item is one rating row: rating the same item again in the same sitting
 * keeps one row, practising it in another sitting adds another, and undoing a
 * rating removes it. Review days are the learner-local days of the rating's own
 * moment, the same day rule practice days use. Finished reviews are sittings
 * that reached their end or were finished early and still hold a rating, so a
 * sitting whose ratings were all undone stops counting.
 *
 * The rows are reduced in the database: one facts row and one grouped day
 * count, whatever the size of the learner's review history.
 */
final readonly class ProgressReviewActivity
{
    /**
     * @return array{items_practised: int, review_days: int, reviews_finished: int}
     */
    public function read(string $timezone): array
    {
        $learnerId = CurrentLearner::requireId();

        $finishedReviews = Review::query()
            ->ownedBy($learnerId)
            ->finishedWithRatings()
            ->selectRaw('count(*)');

        /** @var array<string, mixed> $facts */
        $facts = (array) (DB::query()
            ->from('ratings')
            ->whereExists(fn (Builder $review): Builder => $review
                ->selectRaw('1')
                ->from('reviews')
                ->whereColumn('reviews.id', 'ratings.review_id')
                ->where('reviews.user_id', $learnerId))
            ->selectRaw('COUNT(*) as items_practised')
            ->selectRaw('MIN(created_at) as first_rating_at')
            ->selectRaw('MAX(created_at) as last_rating_at')
            ->selectSub($finishedReviews, 'reviews_finished')
            ->first() ?? []);

        $first = isset($facts['first_rating_at']) ? (string) $facts['first_rating_at'] : null;
        $last = isset($facts['last_rating_at']) ? (string) $facts['last_rating_at'] : null;
        $windows = LearnerCalendar::days($first, $last, $timezone);

        $reviewDays = 0;

        if ($windows !== []) {
            $case = LearnerCalendar::case('r.created_at', $windows);

            $reviewDays = (int) DB::query()
                ->from('ratings as r')
                ->whereExists(fn (Builder $review): Builder => $review
                    ->selectRaw('1')
                    ->from('reviews')
                    ->whereColumn('reviews.id', 'r.review_id')
                    ->where('reviews.user_id', $learnerId))
                ->selectRaw('COUNT(DISTINCT '.$case['sql'].') as review_days', $case['bindings'])
                ->value('review_days');
        }

        return [
            'items_practised' => (int) ($facts['items_practised'] ?? 0),
            'review_days' => $reviewDays,
            'reviews_finished' => (int) ($facts['reviews_finished'] ?? 0),
        ];
    }
}
