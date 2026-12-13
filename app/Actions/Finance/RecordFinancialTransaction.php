<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Models\FinancialTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;

/**
 * The one door a money movement is written through.
 *
 * Every row is append-only, and a Stripe reference makes a replayed delivery a
 * no-op: the same (type, stripe_ref) pair returns null instead of a second row.
 * A manual adjustment has no fixed direction, so the admin must supply one.
 */
final readonly class RecordFinancialTransaction
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function handle(
        FinancialTransactionType $type,
        int $amountCents,
        ?string $stripeRef = null,
        ?User $user = null,
        ?string $plan = null,
        ?CarbonImmutable $occurredAt = null,
        ?FinancialDirection $direction = null,
        array $meta = [],
    ): ?FinancialTransaction {
        if ($amountCents < 0) {
            throw new InvalidArgumentException('A financial amount is never negative.');
        }

        if ($amountCents === 0) {
            return null;
        }

        $direction ??= $type->direction()
            ?? throw new InvalidArgumentException("A {$type->value} needs an explicit direction.");

        if ($stripeRef !== null && $this->alreadyRecorded($type, $stripeRef)) {
            return null;
        }

        try {
            return FinancialTransaction::query()->create([
                'user_id' => $user?->getKey(),
                'type' => $type,
                'direction' => $direction,
                'amount_cents' => $amountCents,
                'currency' => (string) config('billing.currency'),
                'plan' => $plan,
                'stripe_ref' => $stripeRef,
                'occurred_at' => $occurredAt ?? CarbonImmutable::now(),
                'meta' => $meta === [] ? null : $meta,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two deliveries raced past the exists() check; the first one won.
            return null;
        }
    }

    private function alreadyRecorded(FinancialTransactionType $type, string $stripeRef): bool
    {
        return FinancialTransaction::query()
            ->where('type', $type->value)
            ->where('stripe_ref', $stripeRef)
            ->exists();
    }
}
