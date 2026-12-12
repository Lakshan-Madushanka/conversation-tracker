<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\CreditGrant;
use App\Models\Usage;
use App\Models\User;
use App\Support\NumericString;
use Illuminate\Support\Facades\DB;

/**
 * Draws credits for one finished AI call and stores its usage row together.
 *
 * The grants are locked in draw order — trial and plan credits before bought
 * top-ups, earliest expiry first — so two calls finishing at once cannot each
 * read the same credit as still theirs. A call is metered at its true cost
 * even when that pushes the last-drawn grant below zero; the learner's
 * displayed balance clamps at 0, but the ledger keeps the debt honestly.
 *
 * @phpstan-type UsageAttributes array{
 *     subscription_id: int|null,
 *     ai_model_id: int|null,
 *     provider: string,
 *     model: string,
 *     feature: string,
 *     input_tokens: int,
 *     output_tokens: int,
 *     ai_charge: string,
 *     platform_charge: string,
 *     total_charge: string,
 *     period_start: mixed,
 *     period_end: mixed,
 * }
 */
final readonly class DrawCredits
{
    /**
     * @param  array{usage: UsageAttributes, credits_used: string}  $call
     */
    public function handle(User $user, array $call): Usage
    {
        return DB::transaction(function () use ($user, $call): Usage {
            /** @var list<CreditGrant> $grants */
            $grants = CreditGrant::query()
                ->ownedBy($user->getKey())
                ->spendable()
                ->drawOrder()
                ->lockForUpdate()
                ->get()
                ->all();

            $this->draw($grants, $call['credits_used']);

            return Usage::query()->forceCreate($call['usage'] + [
                'user_id' => $user->getKey(),
                'credits_used' => $call['credits_used'],
            ]);
        });
    }

    /**
     * Spends the amount across the grants in order. If the amount outruns the
     * credits on hand, the last grant touched carries the shortfall below zero
     * — a later grant's credits are never spent twice to hide the debt.
     *
     * @param  list<CreditGrant>  $grants
     */
    private function draw(array $grants, string $amount): void
    {
        $left = NumericString::of($amount);
        $last = null;

        foreach ($grants as $grant) {
            $last = $grant;

            if (! $grant->hasRemaining()) {
                continue;
            }

            $remaining = NumericString::of($grant->credits_remaining);

            $take = bccomp($remaining, $left, 8) <= 0
                ? $remaining
                : $left;

            $grant->forceFill([
                'credits_remaining' => bcsub($remaining, $take, 8),
            ])->save();

            $left = bcsub($left, $take, 8);

            if (bccomp($left, '0', 8) === 0) {
                return;
            }
        }

        if ($last instanceof CreditGrant && bccomp($left, '0', 8) > 0) {
            $last->forceFill([
                'credits_remaining' => bcsub(NumericString::of($last->credits_remaining), $left, 8),
            ])->save();
        }
    }
}
