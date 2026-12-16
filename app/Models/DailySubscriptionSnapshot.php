<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\DailySubscriptionSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One night's subscription figures: end-of-day MRR and subscriber counts plus
 * the cumulative trial counters needed to report a range.
 *
 * @property int $id
 * @property Carbon $date
 * @property int $mrr_cents
 * @property int $active_subscribers
 * @property int $on_trial
 * @property int $trials_started
 * @property int $trials_converted
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'date',
    'mrr_cents',
    'active_subscribers',
    'on_trial',
    'trials_started',
    'trials_converted',
])]
#[Table(name: 'daily_subscription_snapshots')]
final class DailySubscriptionSnapshot extends Model
{
    /** @use HasFactory<DailySubscriptionSnapshotFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'mrr_cents' => 'integer',
            'active_subscribers' => 'integer',
            'on_trial' => 'integer',
            'trials_started' => 'integer',
            'trials_converted' => 'integer',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function betweenDates(Builder $query, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $query
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString());
    }
}
