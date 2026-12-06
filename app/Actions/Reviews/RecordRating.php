<?php

declare(strict_types=1);

namespace App\Actions\Reviews;

use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Models\Rating;
use App\Models\Review;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Saves the learner's rating for one item, straight away and exactly once.
 *
 * The key is derived from the review, the item's kind and its identity, so a
 * double tap, a retried request or the same request from two tabs finds the
 * same row. A later rating in that sitting replaces the stored value, while
 * the row's first moment stays put, so a repeat never counts twice and its
 * review day remains the day the item was first rated.
 *
 * The item's schedule is rebuilt from the full rating history in the same
 * transaction, so the stored schedule always matches the history, whichever
 * kind of exercise the rating was given in.
 */
final readonly class RecordRating
{
    public function __construct(private SyncReviewSchedule $schedule) {}

    public function handle(
        Review $review,
        FeedbackType $kind,
        string $itemIdentity,
        ReviewRating $rating,
    ): Rating {
        $key = Rating::keyFor($review->id, $kind, $itemIdentity);

        $attributes = [
            'review_id' => $review->id,
            'kind' => $kind,
            'item_identity' => $itemIdentity,
            'rating' => $rating,
            'unique_key' => $key,
        ];

        $save = static fn (): Rating => Rating::query()->updateOrCreate(['unique_key' => $key], $attributes);

        return DB::transaction(function () use ($review, $kind, $itemIdentity, $save): Rating {
            try {
                $saved = $save();
            } catch (UniqueConstraintViolationException) {
                // Two tabs wrote the same key at once. Retrying finds the row
                // that won and puts this rating on it instead of adding a row.
                $saved = $save();
            }

            $this->schedule->handle((int) $review->user_id, $kind, $itemIdentity);

            return $saved;
        });
    }
}
