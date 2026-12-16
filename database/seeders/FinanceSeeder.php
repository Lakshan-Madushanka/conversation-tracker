<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Models\DailyFinancial;
use App\Models\DailySubscriptionSnapshot;
use App\Models\FinancialTransaction;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Local finance demo data: daily statements and subscription snapshots from
 * the start of the year two years back through today, so every range picker
 * mode has numbers behind it. Transactions give the ledger export something
 * to download. Re-running updates the same rows instead of adding copies.
 */
class FinanceSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->isLocal()) {
            $this->command->warn('The finance demo data is development data, so it only seeds locally.');

            return;
        }

        $today = CarbonImmutable::now()->startOfDay();
        $start = $today->startOfYear()->subYears(2);

        DB::transaction(function () use ($start, $today): void {
            $this->seedDailyFinancials($start, $today);
            $this->seedSnapshots($start->subDay(), $today);
            $this->seedTransactions($start, $today);
        });

        $this->command->info(sprintf(
            'Seeded finance demo data from %s through %s.',
            $start->toDateString(),
            $today->toDateString(),
        ));
    }

    private function seedDailyFinancials(CarbonImmutable $start, CarbonImmutable $end): void
    {
        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $index = (int) $start->diffInDays($day);
            $income = 1800 + (($index * 137) % 4200);
            $negativeDay = $index > 0 && $index % 29 === 0;
            $aiCost = $negativeDay ? $income + 900 : 500 + (($index * 89) % 1700);

            $attributes = [
                'income_cents' => $income,
                'ai_cost_cents' => $aiCost,
                'platform_charge_cents' => intdiv($income * 60, 100),
                'stripe_fee_cents' => intdiv($income * 3, 100),
                'refund_cents' => $index % 19 === 0 ? 1200 : 0,
                'trial_ai_cost_cents' => 200 + (($index * 31) % 500),
                'credits_granted' => '1500.000000',
                'credits_used' => number_format(600 + ($index % 500), 6, '.', ''),
                'credits_expired' => '25.000000',
            ];

            $existing = DailyFinancial::query()
                ->whereDate('date', $day->toDateString())
                ->where('plan', 'plus')
                ->whereNull('feature')
                ->whereNull('ai_model_id')
                ->first();

            if ($existing instanceof DailyFinancial) {
                $existing->update($attributes);

                continue;
            }

            DailyFinancial::query()->create([
                'date' => $day->toDateString(),
                'plan' => 'plus',
                'feature' => null,
                'ai_model_id' => null,
                ...$attributes,
            ]);
        }
    }

    private function seedSnapshots(CarbonImmutable $start, CarbonImmutable $end): void
    {
        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $days = (int) $start->diffInDays($day);
            $active = 6 + intdiv($days, 45);
            $figures = [
                'mrr_cents' => $active * 1200,
                'active_subscribers' => $active,
                'on_trial' => 1 + ($days % 4),
                'trials_started' => 20 + intdiv($days, 21),
                'trials_converted' => 8 + intdiv($days, 48),
            ];

            $existing = DailySubscriptionSnapshot::query()
                ->whereDate('date', $day->toDateString())
                ->first();

            if ($existing instanceof DailySubscriptionSnapshot) {
                $existing->update($figures);

                continue;
            }

            DailySubscriptionSnapshot::query()->create([
                'date' => $day->toDateString(),
                ...$figures,
            ]);
        }
    }

    private function seedTransactions(CarbonImmutable $start, CarbonImmutable $end): void
    {
        $user = User::query()->orderBy('id')->first();

        if (! $user instanceof User) {
            return;
        }

        $plan = SubscriptionPlan::query()->where('slug', 'plus')->first();
        $planPrice = $plan instanceof SubscriptionPlan ? $plan->price_cents : 1200;
        $currency = (string) config('billing.currency');
        $month = $start->startOfMonth();
        $index = 0;

        while ($month->lessThanOrEqualTo($end->startOfMonth())) {
            $occurredAt = $month->setDay(1)->setTime(9, 0);

            $this->seedTransaction(
                $user,
                FinancialTransactionType::SubscriptionPayment,
                FinancialDirection::Income,
                $planPrice,
                $plan instanceof SubscriptionPlan ? $plan->slug : 'plus',
                'seed-sub-'.$month->format('Y-m'),
                $occurredAt,
                [
                    'period_start' => $month->toDateString(),
                    'period_end' => $month->endOfMonth()->toDateString(),
                ],
                $currency,
            );

            if ($index % 4 === 0) {
                $this->seedTransaction(
                    $user,
                    FinancialTransactionType::Topup,
                    FinancialDirection::Income,
                    (int) config('billing.topup.price_cents'),
                    null,
                    'seed-topup-'.$month->format('Y-m'),
                    $occurredAt->addDays(9),
                    null,
                    $currency,
                );
            }

            if ($index % 6 === 5) {
                $this->seedTransaction(
                    $user,
                    FinancialTransactionType::Refund,
                    FinancialDirection::Outcome,
                    1200,
                    $plan instanceof SubscriptionPlan ? $plan->slug : 'plus',
                    'seed-refund-'.$month->format('Y-m'),
                    $occurredAt->addDays(14),
                    null,
                    $currency,
                );
            }

            $month = $month->addMonth();
            $index++;
        }
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function seedTransaction(
        User $user,
        FinancialTransactionType $type,
        FinancialDirection $direction,
        int $amountCents,
        ?string $plan,
        string $reference,
        CarbonImmutable $occurredAt,
        ?array $meta,
        string $currency,
    ): void {
        FinancialTransaction::query()->firstOrCreate(
            [
                'type' => $type->value,
                'stripe_ref' => $reference,
            ],
            [
                'user_id' => $user->id,
                'direction' => $direction,
                'amount_cents' => $amountCents,
                'currency' => $currency,
                'plan' => $plan,
                'occurred_at' => $occurredAt,
                'meta' => $meta,
            ],
        );
    }
}
