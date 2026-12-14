<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\DailyFinancialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One night's slice of the finance report: income, AI cost, margin, fees,
 * refunds and credit movement for a date and one report dimension.
 *
 * The nightly aggregation deletes and rebuilds the rows for its date, so this
 * table is a cached projection rather than history. The history lives in
 * `financial_transactions` and `usage`.
 *
 * @property int $id
 * @property Carbon $date
 * @property string|null $plan
 * @property string|null $feature
 * @property int|null $ai_model_id
 * @property int $income_cents
 * @property int $ai_cost_cents
 * @property int $platform_charge_cents
 * @property int $stripe_fee_cents
 * @property int $refund_cents
 * @property int $trial_ai_cost_cents
 * @property string $credits_granted
 * @property string $credits_used
 * @property string $credits_expired
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'date',
    'plan',
    'feature',
    'ai_model_id',
    'income_cents',
    'ai_cost_cents',
    'platform_charge_cents',
    'stripe_fee_cents',
    'refund_cents',
    'trial_ai_cost_cents',
    'credits_granted',
    'credits_used',
    'credits_expired',
])]
#[Table(name: 'daily_financials')]
final class DailyFinancial extends Model
{
    /** @use HasFactory<DailyFinancialFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'ai_model_id' => 'integer',
            'income_cents' => 'integer',
            'ai_cost_cents' => 'integer',
            'platform_charge_cents' => 'integer',
            'stripe_fee_cents' => 'integer',
            'refund_cents' => 'integer',
            'trial_ai_cost_cents' => 'integer',
            'credits_granted' => 'decimal:6',
            'credits_used' => 'decimal:6',
            'credits_expired' => 'decimal:6',
        ];
    }

    /**
     * The rows whose date falls inside the inclusive range.
     *
     * `whereDate` compares the calendar day rather than the stored timestamp,
     * so the range reads the same on SQLite and MySQL.
     *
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

    /**
     * @return BelongsTo<AiModel, $this>
     */
    public function aiModel(): BelongsTo
    {
        return $this->belongsTo(AiModel::class);
    }
}
