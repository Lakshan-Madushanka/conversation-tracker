<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\AiFeature;
use App\Models\AiModel;
use App\Models\DailyFinancial;
use App\Models\SubscriptionPlan;
use App\Support\NumericString;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The margin breakdown: what each plan, feature, model and provider earned
 * against what its AI usage cost.
 *
 * Plan margin is subscription income less the AI cost the plan's learners
 * generated. Feature, model and provider margin is the platform charge, which
 * is what an AI call earned after the provider was paid. Stripe fees and
 * refunds are not split per dimension, so they are reported on the dashboard
 * rather than apportioned by guesswork.
 */
final readonly class FinanceMargin
{
    /**
     * @return list<array{plan: string, label: string, income_cents: int, ai_cost_cents: int, platform_charge_cents: int, net_cents: int}>
     */
    public function byPlan(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->rows($from, $to)
            ->filter(fn (DailyFinancial $row): bool => $row->plan !== null)
            ->groupBy('plan');

        /** @var Collection<string, SubscriptionPlan> $plansByName */
        $plansByName = SubscriptionPlan::query()->get()->keyBy('slug');

        $result = [];

        foreach ($rows as $plan => $group) {
            $income = (int) $group->sum('income_cents');
            $aiCost = (int) $group->sum('ai_cost_cents');
            $named = $plansByName->get((string) $plan);

            $result[] = [
                'plan' => (string) $plan,
                'label' => $named instanceof SubscriptionPlan ? $named->name : (string) $plan,
                'income_cents' => $income,
                'ai_cost_cents' => $aiCost,
                'platform_charge_cents' => (int) $group->sum('platform_charge_cents'),
                'net_cents' => $income - $aiCost,
            ];
        }

        return $this->sorted($result);
    }

    /**
     * @return list<array{feature: string, label: string, ai_cost_cents: int, platform_charge_cents: int, credits_used: numeric-string}>
     */
    public function byFeature(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->rows($from, $to)
            ->filter(fn (DailyFinancial $row): bool => $row->feature !== null)
            ->groupBy('feature');

        $result = [];

        foreach ($rows as $feature => $group) {
            $result[] = [
                'feature' => (string) $feature,
                'label' => AiFeature::tryFrom((string) $feature)?->label() ?? (string) $feature,
                'ai_cost_cents' => (int) $group->sum('ai_cost_cents'),
                'platform_charge_cents' => (int) $group->sum('platform_charge_cents'),
                'credits_used' => $this->sumCredits($group),
            ];
        }

        return $this->sorted($result, 'platform_charge_cents');
    }

    /**
     * @return list<array{model: string, provider: string, label: string, ai_cost_cents: int, platform_charge_cents: int, credits_used: numeric-string}>
     */
    public function byModel(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->rows($from, $to)
            ->filter(fn (DailyFinancial $row): bool => $row->ai_model_id !== null)
            ->groupBy('ai_model_id');

        $result = [];

        foreach ($rows as $group) {
            /** @var DailyFinancial $first */
            $first = $group->first();
            $model = $first->aiModel;

            $result[] = [
                'model' => $model instanceof AiModel ? $model->model : 'Unknown model',
                'provider' => $model instanceof AiModel ? $model->provider : 'unknown',
                'label' => $model instanceof AiModel
                    ? ($model->display_name ?? $model->model)
                    : 'Unknown model',
                'ai_cost_cents' => (int) $group->sum('ai_cost_cents'),
                'platform_charge_cents' => (int) $group->sum('platform_charge_cents'),
                'credits_used' => $this->sumCredits($group),
            ];
        }

        return $this->sorted($result, 'platform_charge_cents');
    }

    /**
     * @return list<array{provider: string, label: string, ai_cost_cents: int, platform_charge_cents: int, credits_used: numeric-string}>
     */
    public function byProvider(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->rows($from, $to)
            ->filter(fn (DailyFinancial $row): bool => $row->aiModel instanceof AiModel)
            ->groupBy(fn (DailyFinancial $row): string => (string) $row->aiModel?->provider);

        $result = [];

        foreach ($rows as $provider => $group) {
            $result[] = [
                'provider' => (string) $provider,
                'label' => ucfirst((string) $provider),
                'ai_cost_cents' => (int) $group->sum('ai_cost_cents'),
                'platform_charge_cents' => (int) $group->sum('platform_charge_cents'),
                'credits_used' => $this->sumCredits($group),
            ];
        }

        return $this->sorted($result, 'platform_charge_cents');
    }

    /**
     * @return Collection<int, DailyFinancial>
     */
    private function rows(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DailyFinancial::query()
            ->with('aiModel')
            ->betweenDates($from, $to)
            ->get();
    }

    /**
     * @param  Collection<int, DailyFinancial>  $group
     * @return numeric-string
     */
    private function sumCredits(Collection $group): string
    {
        $total = '0.000000';

        foreach ($group as $row) {
            $total = bcadd($total, NumericString::of($row->credits_used), 6);
        }

        return $total;
    }

    /**
     * @template T of array<string, mixed>
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    private function sorted(array $rows, string $column = 'net_cents'): array
    {
        usort(
            $rows,
            static fn (array $left, array $right): int => (int) ($right[$column] ?? 0) <=> (int) ($left[$column] ?? 0),
        );

        return $rows;
    }
}
