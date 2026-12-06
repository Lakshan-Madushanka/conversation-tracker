<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\User;
use App\Support\CurrentLearner;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The one ownership rule for a root or identity-keyed model.
 *
 * Every row is stamped with the current learner when it is created, can be
 * narrowed to one learner by `ownedBy`, and resolves its route binding only
 * inside the signed-in learner's rows. A missing learner makes a binding
 * resolve nothing, so a guessed id never reaches another learner's row.
 */
trait BelongsToLearner
{
    protected static function bootBelongsToLearner(): void
    {
        static::creating(function (self $model): void {
            if ($model->getAttribute('user_id') !== null) {
                return;
            }

            $model->setAttribute('user_id', CurrentLearner::requireId());
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Narrow a query to one learner's rows.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function ownedBy(Builder $query, int $learnerId): Builder
    {
        return $query->where($query->qualifyColumn('user_id'), $learnerId);
    }

    /**
     * @param  Builder<self>  $query
     * @param  mixed  $value
     * @param  string|null  $field
     * @return Builder<self>
     */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $query = $query->where($this->qualifyColumn($field ?? $this->getRouteKeyName()), $value);

        $learnerId = CurrentLearner::id();

        return $learnerId === null
            ? $query->whereRaw('1 = 0')
            : $query->where($this->qualifyColumn('user_id'), $learnerId);
    }
}
