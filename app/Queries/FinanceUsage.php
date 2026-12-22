<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Usage;
use App\Support\Money;
use App\Support\NumericString;
use Carbon\CarbonImmutable;

/**
 * Projects a day's recorded usage into the dimensions of the finance statement.
 *
 * Charges retain their stored precision until the day's totals are rounded.
 * Trial charges are allocated first so their subtotal remains part of AI cost.
 *
 * @phpstan-type UsageBucket array{
 *     plan: string|null, feature: string, ai_model_id: int|null,
 *     ai_cost_cents: int, trial_ai_cost_cents: int, platform_charge_cents: int,
 *     credits_used: numeric-string, trial: numeric-string, paid: numeric-string,
 *     platform: numeric-string
 * }
 */
final readonly class FinanceUsage
{
    public function __construct(private PlanPriceLookup $plans) {}

    public static function key(?string $plan, ?string $feature, ?int $model): string
    {
        return ($plan ?? '').'|'.($feature ?? '').'|'.($model ?? '');
    }

    /** @return array<string, UsageBucket> */
    public function forDay(CarbonImmutable $day): array
    {
        $plans = $this->plans->plansByPrice();
        $buckets = [];

        Usage::query()->with('subscription')
            ->whereBetween('created_at', [$day->startOfDay(), $day->endOfDay()])
            ->each(function (Usage $usage) use (&$buckets, $plans): void {
                $plan = $usage->subscription === null
                    ? null
                    : $plans->get((string) $usage->subscription->stripe_price)?->slug;
                $feature = $usage->feature->value;
                $key = self::key($plan, $feature, $usage->ai_model_id);
                $buckets[$key] ??= [
                    'plan' => $plan,
                    'feature' => $feature,
                    'ai_model_id' => $usage->ai_model_id,
                    'ai_cost_cents' => 0,
                    'trial_ai_cost_cents' => 0,
                    'platform_charge_cents' => 0,
                    'credits_used' => '0.000000',
                    'trial' => '0.00000000',
                    'paid' => '0.00000000',
                    'platform' => '0.00000000',
                ];

                $kind = $usage->subscription_id === null ? 'trial' : 'paid';
                $buckets[$key][$kind] = bcadd($buckets[$key][$kind], NumericString::of($usage->ai_charge), 8);
                $buckets[$key]['platform'] = bcadd($buckets[$key]['platform'], NumericString::of($usage->platform_charge), 8);
                $buckets[$key]['credits_used'] = bcadd($buckets[$key]['credits_used'], NumericString::of($usage->credits_used), 6);
            });

        ksort($buckets);
        $charge = '0.00000000';
        $platform = '0.00000000';

        foreach ($buckets as &$bucket) {
            $before = Money::toCents($charge);
            $charge = bcadd($charge, $bucket['trial'], 8);
            $bucket['trial_ai_cost_cents'] = Money::toCents($charge) - $before;
            $bucket['ai_cost_cents'] = $bucket['trial_ai_cost_cents'];
            $before = Money::toCents($platform);
            $platform = bcadd($platform, $bucket['platform'], 8);
            $bucket['platform_charge_cents'] = Money::toCents($platform) - $before;
        }
        unset($bucket);

        foreach ($buckets as &$bucket) {
            $before = Money::toCents($charge);
            $charge = bcadd($charge, $bucket['paid'], 8);
            $bucket['ai_cost_cents'] += Money::toCents($charge) - $before;
        }
        unset($bucket);

        return $buckets;
    }
}
