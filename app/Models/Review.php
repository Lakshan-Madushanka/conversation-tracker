<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToLearner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One review sitting: the fixed list of items the learner works through.
 *
 * The review keeps no copy of the items' text. It names them by identity, so
 * the current words are read again whenever a card is shown and a review left
 * open for a long time still shows what the learner actually saved.
 *
 * `is_daily_review` marks a review started from the day's suggestion;
 * `completed_on` is the learner's local day the finish screen was reached,
 * so "You've reviewed today" can be worked out. A review left part-way
 * keeps `completed_on` null.
 *
 * `is_custom_review` marks a sitting the learner chose themselves, and
 * `finished_at` is the moment the finish screen was reached — every item rated,
 * or the learner chose to finish early. A sitting that was never finished has
 * no `finished_at`, so the recent results list only ever holds reviews the
 * learner actually ended.
 *
 * @property int $id
 * @property int $user_id
 * @property bool $is_daily_review
 * @property bool $is_custom_review
 * @property CarbonImmutable|null $completed_on
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['is_daily_review', 'is_custom_review', 'completed_on', 'finished_at'])]
final class Review extends Model
{
    use BelongsToLearner;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_daily_review' => 'boolean',
            'is_custom_review' => 'boolean',
            'completed_on' => 'immutable_date',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /**
     * The items in the order the learner meets them.
     *
     * @return HasMany<ReviewItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReviewItem::class)->orderBy('position');
    }

    /**
     * The ratings given so far, one per item at most.
     *
     * @return HasMany<Rating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    /**
     * A sitting that reached the finish screen, every item rated or finished
     * early, and still holds at least one rating. Undoing every rating stops it
     * counting, so the same rule answers Progress and Home.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function finishedWithRatings(Builder $query): Builder
    {
        return $query
            ->whereNotNull('finished_at')
            ->whereHas('ratings');
    }
}
