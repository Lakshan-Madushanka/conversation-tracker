<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\AiModel;
use App\Models\DailyFinancial;
use App\Models\Usage;
use App\Support\Money;
use App\Support\NumericString;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Reads closed statements and overlays today's recorded usage without writing.
 * Income, fees and credit grants retain their nightly statement values.
 */
final readonly class FinanceStatement
{
    public function __construct(private FinanceUsage $usage) {}

    public function trialCost(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) $this->rows($from, $to)->sum('trial_ai_cost_cents');
    }

    /**
     * Recover recorded precision for days with retained usage. Closed days
     * without usage retain their statement values.
     *
     * @param  Collection<int, DailyFinancial>  $rows
     * @return array<string, array{trial: numeric-string, ai: numeric-string, credits: numeric-string}>
     */
    public function displayAdjustments(Collection $rows, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $amounts = [];
        Usage::query()->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->each(function (Usage $usage) use (&$amounts): void {
                $date = $usage->created_at->toDateString();
                $amounts[$date] ??= ['trial' => '0.00000000', 'ai' => '0.00000000', 'credits' => '0.000000'];
                $charge = NumericString::of($usage->ai_charge);
                $amounts[$date]['ai'] = bcadd($amounts[$date]['ai'], $charge, 8);

                if ($usage->subscription_id === null) {
                    $amounts[$date]['trial'] = bcadd($amounts[$date]['trial'], $charge, 8);
                    $amounts[$date]['credits'] = bcadd($amounts[$date]['credits'], NumericString::of($usage->credits_used), 6);
                }
            });

        foreach ($rows as $row) {
            $date = $row->date->toDateString();

            if (! isset($amounts[$date])) {
                continue;
            }

            $amounts[$date]['ai'] = bcsub($amounts[$date]['ai'], Money::toDollars($row->ai_cost_cents), 8);
            $amounts[$date]['trial'] = bcsub($amounts[$date]['trial'], Money::toDollars($row->trial_ai_cost_cents), 8);
        }

        return $amounts;
    }

    /** @return Collection<int, DailyFinancial> */
    public function rows(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $rows = DailyFinancial::query()->with('aiModel')->betweenDates($from, $to)->get()->toBase();
        $today = CarbonImmutable::today();

        if ($from->startOfDay()->gt($today) || $to->startOfDay()->lt($today)) {
            return $rows;
        }

        $usage = $this->usage->forDay($today);

        if ($usage === []) {
            return $rows;
        }

        $todayRows = $rows->filter(fn (DailyFinancial $row): bool => $row->date->toDateString() === $today->toDateString())
            ->keyBy(fn (DailyFinancial $row): string => FinanceUsage::key($row->plan, $row->feature, $row->ai_model_id));

        foreach ($todayRows as $row) {
            $row->forceFill([
                'ai_cost_cents' => 0,
                'trial_ai_cost_cents' => 0,
                'platform_charge_cents' => 0,
                'credits_used' => '0.000000',
            ]);
        }

        $models = AiModel::query()->whereIn('id', array_filter(array_column($usage, 'ai_model_id')))->get()->keyBy('id');

        foreach ($usage as $key => $bucket) {
            $row = $todayRows->get($key);

            if (! $row instanceof DailyFinancial) {
                $row = new DailyFinancial([
                    'date' => $today,
                    'plan' => $bucket['plan'],
                    'feature' => $bucket['feature'],
                    'ai_model_id' => $bucket['ai_model_id'],
                    'income_cents' => 0,
                    'stripe_fee_cents' => 0,
                    'refund_cents' => 0,
                    'credits_granted' => '0.000000',
                    'credits_expired' => '0.000000',
                ]);
                $row->setRelation('aiModel', $models->get($bucket['ai_model_id']));
                $todayRows->put($key, $row);
            }

            $row->forceFill([
                'ai_cost_cents' => $bucket['ai_cost_cents'],
                'trial_ai_cost_cents' => $bucket['trial_ai_cost_cents'],
                'platform_charge_cents' => $bucket['platform_charge_cents'],
                'credits_used' => $bucket['credits_used'],
            ]);
        }

        return $rows->reject(fn (DailyFinancial $row): bool => $row->date->toDateString() === $today->toDateString())
            ->concat($todayRows)->values();
    }
}
