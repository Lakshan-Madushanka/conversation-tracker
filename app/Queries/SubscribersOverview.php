<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\FinancialTransactionType;
use App\Models\FinancialTransaction;
use App\Models\SubscriptionPlan;
use App\Models\Usage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Cashier\Subscription;

/**
 * The figures the subscribers directory shows above the table.
 *
 * The headcounts read the same local rows the directory lists: a current
 * subscriber is one whose subscription still holds premium access or whose
 * generic trial is running, and an ended one is the same population minus
 * current. MRR comes from the finance overview so both dashboards agree. The
 * money figures count only transactions attached to an account, within the
 * directory's chosen date range when it has one.
 */
final readonly class SubscribersOverview
{
    /** The transaction types the directory counts as income. */
    private const array INCOME_TYPES = [
        FinancialTransactionType::SubscriptionPayment->value,
        FinancialTransactionType::Topup->value,
    ];

    /** The transaction types the directory subtracts from income. */
    private const array OUTCOME_TYPES = [
        FinancialTransactionType::Refund->value,
        FinancialTransactionType::Dispute->value,
    ];

    /** The Stripe states whose row, while not past its end date, still counts. */
    private const array CURRENT_STATUSES = ['active', 'trialing', 'pending', 'past_due'];

    public function __construct(
        private FinanceOverview $finance,
        private PlanPriceLookup $lookup,
    ) {}

    /**
     * @return array{
     *     current: int,
     *     on_trial: int,
     *     ended: int,
     *     mrr_cents: int,
     *     period_income_cents: int,
     *     period_net_cents: int,
     *     period_outcome_cost: string,
     *     net_negative: int,
     *     plans: list<array{slug: string, name: string, members: int}>
     * }
     */
    public function summary(CarbonImmutable $now, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        [$currentSql, $currentBindings] = $this->currentSubscriptionSql($now);
        $income = $this->sumTypes(self::INCOME_TYPES, $from, $to);

        return [
            'current' => $this->eligible(User::query())
                ->whereRaw(
                    '((users.trial_ends_at is not null and users.trial_ends_at > ?) or exists ('.$currentSql.'))',
                    [$now->toDateTimeString(), ...$currentBindings],
                )
                ->count(),
            'on_trial' => $this->eligible(User::query())
                ->whereRaw('(users.trial_ends_at is not null and users.trial_ends_at > ?)', [$now->toDateTimeString()])
                ->whereRaw('not exists ('.$currentSql.')', $currentBindings)
                ->count(),
            'ended' => $this->eligible(User::query())
                ->whereRaw('(users.trial_ends_at is null or users.trial_ends_at <= ?)', [$now->toDateTimeString()])
                ->whereRaw('not exists ('.$currentSql.')', $currentBindings)
                ->count(),
            'mrr_cents' => $this->finance->currentSubscriptions($now)['mrr_cents'],
            'period_income_cents' => $income,
            'period_net_cents' => $income - $this->sumTypes(self::OUTCOME_TYPES, $from, $to),
            'period_outcome_cost' => $this->usageCost($from, $to),
            'net_negative' => $this->netNegativeCount($from, $to),
            'plans' => $this->planBreakdown($now),
        ];
    }

    /**
     * The same account population the directory lists: a subscription row, or
     * a trial that was used or is still running.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function eligible(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query
                ->has('subscriptions')
                ->orWhereNotNull('trial_used_at')
                ->orWhereNotNull('trial_ends_at');
        });
    }

    /**
     * @param  list<string>  $types
     */
    private function sumTypes(array $types, ?CarbonImmutable $from, ?CarbonImmutable $to): int
    {
        $query = FinancialTransaction::query()
            ->whereNotNull('user_id')
            ->whereIn('type', $types);

        if ($from instanceof CarbonImmutable) {
            $query->where('occurred_at', '>=', $from);
        }

        if ($to instanceof CarbonImmutable) {
            $query->where('occurred_at', '<=', $to->endOfDay());
        }

        return (int) $query->sum('amount_cents');
    }

    /** Total AI cost caused by accounts in the chosen window (unrounded dollars). */
    private function usageCost(?CarbonImmutable $from, ?CarbonImmutable $to): string
    {
        $query = Usage::query()->whereNotNull('user_id');

        if ($from instanceof CarbonImmutable) {
            $query->where('created_at', '>=', $from);
        }

        if ($to instanceof CarbonImmutable) {
            $query->where('created_at', '<=', $to->endOfDay());
        }

        return (string) ($query->sum('ai_charge') ?? '0');
    }

    private function netNegativeCount(?CarbonImmutable $from, ?CarbonImmutable $to): int
    {
        $gross = $this->perUserSumSql(self::INCOME_TYPES, $from, $to);
        $outcome = $this->perUserSumSql(self::OUTCOME_TYPES, $from, $to);

        return $this->eligible(User::query())
            ->whereRaw("({$gross[0]}) - ({$outcome[0]}) < 0", [...$gross[1], ...$outcome[1]])
            ->count();
    }

    /**
     * @return list<array{slug: string, name: string, members: int}>
     */
    private function planBreakdown(CarbonImmutable $now): array
    {
        $breakdown = [];

        foreach (SubscriptionPlan::query()->inCatalogueOrder()->with('prices')->get() as $plan) {
            $priceIds = $this->lookup->priceIdsForPlan($plan);

            if ($priceIds === []) {
                continue;
            }

            $members = Subscription::query()
                ->whereIn('stripe_price', $priceIds)
                ->whereIn('stripe_status', self::CURRENT_STATUSES)
                ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
                ->distinct()
                ->count('user_id');

            $breakdown[] = ['slug' => $plan->slug, 'name' => $plan->name, 'members' => $members];
        }

        return $breakdown;
    }

    /**
     * One subscription row whose state reads as premium access right now,
     * mirroring the directory's own status filter.
     *
     * @return array{0: literal-string, 1: list<string>}
     */
    private function currentSubscriptionSql(CarbonImmutable $now): array
    {
        $nowString = $now->toDateTimeString();

        return [
            "select 1 from subscriptions s where s.user_id = users.id and (
                (s.stripe_status in ('active', 'trialing', 'pending', 'past_due') and (s.ends_at is null or s.ends_at > ?))
                or (s.stripe_status in ('canceled', 'incomplete_expired') and s.ends_at is not null and s.ends_at > ?)
            )",
            [$nowString, $nowString],
        ];
    }

    /**
     * The SUM of the given transaction types for one account inside the chosen
     * window, correlated against the outer `users` row.
     *
     * @param  list<string>  $types
     * @return array{0: literal-string, 1: list<string>}
     */
    private function perUserSumSql(array $types, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        /** @var literal-string $sql */
        $sql = implode('', [
            'select coalesce(sum(ft.amount_cents), 0) from financial_transactions ft where ft.user_id = users.id and ft.type in (',
            implode(', ', array_fill(0, count($types), '?')),
            ')',
            $from instanceof CarbonImmutable ? ' and ft.occurred_at >= ?' : '',
            $to instanceof CarbonImmutable ? ' and ft.occurred_at <= ?' : '',
        ]);
        $bindings = $types;

        if ($from instanceof CarbonImmutable) {
            $bindings[] = $from->toDateTimeString();
        }

        if ($to instanceof CarbonImmutable) {
            $bindings[] = $to->endOfDay()->toDateTimeString();
        }

        return [$sql, $bindings];
    }
}
