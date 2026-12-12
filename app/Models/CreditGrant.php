<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CreditGrantType;
use App\Models\Concerns\BelongsToLearner;
use App\Support\NumericString;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Factories\CreditGrantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One batch of credits granted to a learner: a trial, a plan period, or a
 * top-up. The ledger is a list of these rows, each with its own value and
 * expiry, so usage can draw trial and plan credits before top-ups and the
 * earliest expiry first.
 *
 * Overshoot is honest: a call that started while credits remained is allowed
 * to finish, and the drawn grant may end up below zero carrying the true debt.
 * The balance a learner sees is clamped at 0 elsewhere.
 *
 * @property int $id
 * @property int $user_id
 * @property CreditGrantType $type
 * @property string $credits
 * @property string $credits_remaining
 * @property string $credit_value
 * @property string|null $stripe_ref
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['type', 'credits', 'credits_remaining', 'credit_value', 'stripe_ref', 'expires_at'])]
final class CreditGrant extends Model
{
    /** @use HasFactory<CreditGrantFactory> */
    use BelongsToLearner, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CreditGrantType::class,
            'credits' => 'decimal:8',
            'credits_remaining' => 'decimal:8',
            'credit_value' => 'decimal:8',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Grants whose credits are still spendable at the given moment.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function spendable(Builder $query, ?CarbonImmutable $now = null): Builder
    {
        return $query->where('expires_at', '>', $now ?? now());
    }

    /**
     * The order usage draws grants: trial and plan credits before bought
     * top-ups, then the grant that expires soonest, then oldest first.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function drawOrder(Builder $query): Builder
    {
        return $query
            ->orderByRaw('case when type = ? then 1 else 0 end', [CreditGrantType::Topup->value])
            ->orderBy('expires_at')
            ->orderBy('id');
    }

    /** Whether this grant still has credits to draw. */
    public function hasRemaining(): bool
    {
        return bccomp(NumericString::of($this->credits_remaining), '0', 8) > 0;
    }
}
