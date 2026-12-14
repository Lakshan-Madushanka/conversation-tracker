<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use Database\Factories\FinancialTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One append-only money movement: a subscription payment, a top-up, a refund,
 * a dispute, a Stripe fee or a manual adjustment.
 *
 * Rows are written from webhooks and admin adjustments, never per AI call —
 * `usage` already records the AI cost. The unique (type, stripe_ref) pair makes
 * a replayed Stripe delivery a no-op, and nothing in the app edits history.
 *
 * @property int $id
 * @property int|null $user_id
 * @property FinancialTransactionType $type
 * @property FinancialDirection $direction
 * @property int $amount_cents
 * @property string $currency
 * @property string|null $plan
 * @property string|null $stripe_ref
 * @property Carbon $occurred_at
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'type',
    'direction',
    'amount_cents',
    'currency',
    'plan',
    'stripe_ref',
    'occurred_at',
    'meta',
])]
#[Table(name: 'financial_transactions')]
#[UseEloquentBuilder(FinancialTransactionBuilder::class)]
final class FinancialTransaction extends Model
{
    /** @use HasFactory<FinancialTransactionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FinancialTransactionType::class,
            'direction' => FinancialDirection::class,
            'amount_cents' => 'integer',
            'occurred_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('Financial transactions are append-only.');
        });

        self::deleting(static function (): never {
            throw new LogicException('Financial transactions are append-only.');
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
