<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Models\AuditLog;
use App\Models\CreditGrant;
use App\Models\DailyFinancial;
use App\Models\FinancialTransaction;
use App\Models\SubscriptionPlan;
use App\Models\Usage;
use App\Support\Money;
use App\Support\NumericString;
use App\Support\RevenueAccrual;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Subscription;

/**
 * Rebuilds one date of the finance report from the ledgers.
 *
 * The nightly run deletes the date's rows and derives them again, so a late
 * webhook or a corrected rate is reflected by the next run rather than by
 * editing an aggregate. Income is accrued per plan; AI cost, margin and credit
 * use are grouped by plan, feature and model; fees and refunds are recognised
 * when they occurred. Credits granted and expired sit on one ungrouped row.
 *
 * @phpstan-type Bucket array{
 *     plan: string|null,
 *     feature: string|null,
 *     ai_model_id: int|null,
 *     income_cents: int,
 *     ai_cost_cents: int,
 *     platform_charge_cents: int,
 *     stripe_fee_cents: int,
 *     refund_cents: int,
 *     trial_ai_cost_cents: int,
 *     credits_granted: numeric-string,
 *     credits_used: numeric-string,
 *     credits_expired: numeric-string,
 * }
 */
final readonly class AggregateDailyFinancials
{
    public function __construct(
        private RevenueAccrual $accrual,
        private RecordAudit $recordAudit,
    ) {}

    public function handle(CarbonImmutable $date): void
    {
        $day = $date->startOfDay();
        $from = $day;
        $to = $day->endOfDay();

        /** @var array<string, Bucket> $buckets */
        $buckets = [];

        $this->addTransactions($buckets, $day, $from, $to);
        $this->addUsage($buckets, $from, $to);
        $expired = $this->addCreditMovement($buckets, $from, $to);

        DB::transaction(function () use ($buckets, $day): void {
            DailyFinancial::query()
                ->whereDate('date', $day->toDateString())
                ->delete();

            foreach ($buckets as $bucket) {
                if (! $this->hasFigures($bucket)) {
                    continue;
                }

                DailyFinancial::query()->create([
                    'date' => $day->toDateString(),
                    'plan' => $bucket['plan'],
                    'feature' => $bucket['feature'],
                    'ai_model_id' => $bucket['ai_model_id'],
                    'income_cents' => $bucket['income_cents'],
                    'ai_cost_cents' => $bucket['ai_cost_cents'],
                    'platform_charge_cents' => $bucket['platform_charge_cents'],
                    'stripe_fee_cents' => $bucket['stripe_fee_cents'],
                    'refund_cents' => $bucket['refund_cents'],
                    'trial_ai_cost_cents' => $bucket['trial_ai_cost_cents'],
                    'credits_granted' => $bucket['credits_granted'],
                    'credits_used' => $bucket['credits_used'],
                    'credits_expired' => $bucket['credits_expired'],
                ]);
            }
        });

        if (bccomp(NumericString::of($expired), '0', 6) !== 0) {
            $this->auditExpiry($day, $expired);
        }
    }

    /**
     * One row per date records natural credit expiry, so a later re-run does
     * not append a duplicate audit for the same day.
     */
    private function auditExpiry(CarbonImmutable $day, string $expired): void
    {
        $alreadyAudited = AuditLog::query()
            ->where('event', AuditAction::CreditExpired->value)
            ->where('properties->date', $day->toDateString())
            ->exists();

        if ($alreadyAudited) {
            return;
        }

        $this->recordAudit->handle(
            actorType: AuditActorType::System,
            action: AuditAction::CreditExpired,
            newValues: [
                'date' => $day->toDateString(),
                'credits' => $expired,
            ],
        );
    }

    /**
     * @param  array<string, Bucket>  $buckets
     */
    private function addTransactions(
        array &$buckets,
        CarbonImmutable $day,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): void {
        $transactions = FinancialTransaction::query()
            ->where(function ($query) use ($from, $to): void {
                $query->whereBetween('occurred_at', [$from, $to])
                    ->orWhere('type', FinancialTransactionType::SubscriptionPayment->value);
            })
            ->get();

        foreach ($transactions as $transaction) {
            $cents = $this->accrual->centsForDate($transaction, $day);

            if ($cents === 0) {
                continue;
            }

            $key = $this->key($transaction->plan, null, null);
            $buckets[$key] ??= $this->emptyBucket($transaction->plan, null, null);

            match ($transaction->type) {
                FinancialTransactionType::SubscriptionPayment,
                FinancialTransactionType::Topup => $buckets[$key]['income_cents'] += $cents,
                FinancialTransactionType::Refund,
                FinancialTransactionType::Dispute => $buckets[$key]['refund_cents'] += $cents,
                FinancialTransactionType::StripeFee => $buckets[$key]['stripe_fee_cents'] += $cents,
                FinancialTransactionType::ManualAdjustment => $transaction->direction === FinancialDirection::Income
                    ? $buckets[$key]['income_cents'] += $cents
                    : $buckets[$key]['refund_cents'] += $cents,
            };
        }
    }

    /**
     * @param  array<string, Bucket>  $buckets
     */
    private function addUsage(
        array &$buckets,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): void {
        $plansByPrice = SubscriptionPlan::query()
            ->whereNotNull('stripe_price_id')
            ->get()
            ->keyBy('stripe_price_id');

        Usage::query()
            ->with('subscription')
            ->whereBetween('created_at', [$from, $to])
            ->each(function (Usage $usage) use (&$buckets, $plansByPrice): void {
                $plan = $usage->subscription instanceof Subscription
                    ? $plansByPrice->get((string) $usage->subscription->stripe_price)?->slug
                    : null;
                $key = $this->key($plan, $usage->feature->value, $usage->ai_model_id);
                $buckets[$key] ??= $this->emptyBucket($plan, $usage->feature->value, $usage->ai_model_id);

                $aiCost = Money::toCents(NumericString::of($usage->ai_charge));

                $buckets[$key]['ai_cost_cents'] += $aiCost;
                $buckets[$key]['platform_charge_cents'] += Money::toCents(NumericString::of($usage->platform_charge));
                $buckets[$key]['credits_used'] = bcadd(
                    $buckets[$key]['credits_used'],
                    NumericString::of($usage->credits_used),
                    6,
                );

                if ($usage->subscription_id === null) {
                    $buckets[$key]['trial_ai_cost_cents'] += $aiCost;
                }
            });
    }

    /**
     * @param  array<string, Bucket>  $buckets
     */
    private function addCreditMovement(
        array &$buckets,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): string {
        $key = $this->key(null, null, null);
        $granted = '0.000000';
        $expired = '0.000000';

        CreditGrant::query()
            ->whereBetween('created_at', [$from, $to])
            ->each(function (CreditGrant $grant) use (&$granted): void {
                $granted = bcadd($granted, NumericString::of($grant->credits), 6);
            });

        CreditGrant::query()
            ->whereBetween('expires_at', [$from, $to])
            ->each(function (CreditGrant $grant) use (&$expired): void {
                $remaining = NumericString::of($grant->credits_remaining);

                if (bccomp($remaining, '0', 6) > 0) {
                    $expired = bcadd($expired, $remaining, 6);
                }
            });

        if (bccomp($granted, '0', 6) === 0 && bccomp($expired, '0', 6) === 0) {
            return $expired;
        }

        $buckets[$key] ??= $this->emptyBucket(null, null, null);
        $buckets[$key]['credits_granted'] = $granted;
        $buckets[$key]['credits_expired'] = $expired;

        return $expired;
    }

    private function key(?string $plan, ?string $feature, ?int $aiModelId): string
    {
        return ($plan ?? '').'|'.($feature ?? '').'|'.($aiModelId ?? '');
    }

    /**
     * @return Bucket
     */
    private function emptyBucket(?string $plan, ?string $feature, ?int $aiModelId): array
    {
        return [
            'plan' => $plan,
            'feature' => $feature,
            'ai_model_id' => $aiModelId,
            'income_cents' => 0,
            'ai_cost_cents' => 0,
            'platform_charge_cents' => 0,
            'stripe_fee_cents' => 0,
            'refund_cents' => 0,
            'trial_ai_cost_cents' => 0,
            'credits_granted' => '0.000000',
            'credits_used' => '0.000000',
            'credits_expired' => '0.000000',
        ];
    }

    /**
     * @param  Bucket  $bucket
     */
    private function hasFigures(array $bucket): bool
    {
        return $bucket['income_cents'] !== 0
            || $bucket['ai_cost_cents'] !== 0
            || $bucket['platform_charge_cents'] !== 0
            || $bucket['stripe_fee_cents'] !== 0
            || $bucket['refund_cents'] !== 0
            || $bucket['trial_ai_cost_cents'] !== 0
            || bccomp($bucket['credits_granted'], '0', 6) !== 0
            || bccomp($bucket['credits_used'], '0', 6) !== 0
            || bccomp($bucket['credits_expired'], '0', 6) !== 0;
    }
}
