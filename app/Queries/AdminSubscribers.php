<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\CreditGrantType;
use App\Enums\FinancialTransactionType;
use App\Enums\SubscriberDuration;
use App\Enums\SubscriberSort;
use App\Enums\SubscriberStatusFilter;
use App\Models\User;
use App\Support\AdminSubscriberFilters;
use App\Support\SearchText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * The accounts the subscribers directory lists: everyone with a Stripe
 * subscription row or generic-trial history, narrowed by the search, status,
 * plan, dates, triage flags and sort the admin chose.
 *
 * Each row carries its billing figures as scalar subqueries beside the
 * account columns, so one page needs one statement and the paginator's count
 * never runs them (aggregate columns are stripped for counting). The status
 * filters below are SQL mirrors of SubscriberStatus::fromState applied to the
 * subscription that currently, or most recently, covers the account; a status
 * only disagrees with the derived value when an account holds two live
 * subscription rows at once, which the billing flows never create.
 *
 * The chosen date range narrows both the subscribed-date filter and the
 * income figures, so a row's numbers always describe the window on screen.
 *
 * @phpstan-type FilterFragment array{0: literal-string, 1: list<string>}
 */
final readonly class AdminSubscribers
{
    /** How many subscribers the directory shows at a time. */
    public const int PER_PAGE = 25;

    public function __construct(private PlanPriceLookup $lookup) {}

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

    /** Stripe states where a live subscription still reads as Active. */
    private const array PAID_STATUSES = ['active', 'trialing', 'pending'];

    /**
     * How many directory rows match the filters — the count an attention
     * link promises the list it opens will hold.
     */
    public function countMatching(AdminSubscriberFilters $filters, CarbonImmutable $now): int
    {
        return $this->filteredQuery($filters, $now)->count();
    }

    /**
     * One page of subscriber rows, ordered by the chosen sort, with the
     * paginator's links carrying the current filters.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(AdminSubscriberFilters $filters, CarbonImmutable $now): LengthAwarePaginator
    {
        return $this->applySort($this->query($filters, $now), $filters)
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Every subscriber row the filters match, in the same order, for the CSV
     * export. This is the one place the directory reads past the page.
     *
     * @return Collection<int, User>
     */
    public function rows(AdminSubscriberFilters $filters, CarbonImmutable $now): Collection
    {
        return $this->applySort($this->query($filters, $now), $filters)->get();
    }

    /**
     * @return Builder<User>
     */
    private function query(AdminSubscriberFilters $filters, CarbonImmutable $now): Builder
    {
        [$from, $to] = $filters->range($now);

        return $this->applySelect($this->filteredQuery($filters, $now), $from, $to, $now);
    }

    /**
     * The matched accounts before the per-row billing scalars are added, so
     * counting never carries the select list.
     *
     * @return Builder<User>
     */
    private function filteredQuery(AdminSubscriberFilters $filters, CarbonImmutable $now): Builder
    {
        $query = User::query();
        [$from, $to] = $filters->range($now);

        if ($filters->hasSearch()) {
            $this->applySearch($query, $filters->search());
        }

        $this->applyEligibility($query);
        $this->applyStatusFilter($query, $filters, $now);
        $this->applyPlanFilter($query, $filters, $now);
        $this->applySubscribedRange($query, $from, $to);
        $this->applyDuration($query, $filters->duration(), $now);
        $this->applyTriage($query, $filters, $from, $to);

        return $query;
    }

    /**
     * The accounts the directory knows about at all: a subscription row, or a
     * trial that was used or is still running.
     *
     * @param  Builder<User>  $query
     */
    private function applyEligibility(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query
                ->has('subscriptions')
                ->orWhereNotNull('trial_used_at')
                ->orWhereNotNull('trial_ends_at');
        });
    }

    /**
     * @param  Builder<User>  $query
     */
    private function applyStatusFilter(Builder $query, AdminSubscriberFilters $filters, CarbonImmutable $now): void
    {
        $nowString = $now->toDateTimeString();
        $inTrial = '(users.trial_ends_at is not null and users.trial_ends_at > ?)';
        [$currentSql, $currentBindings] = $this->currentSubscriptionSql($now);
        [$paidSql, $paidBindings] = $this->liveSubscriptionSql($now, self::PAID_STATUSES);
        [$pastDueSql, $pastDueBindings] = $this->liveSubscriptionSql($now, ['past_due']);
        [$graceSql, $graceBindings] = $this->liveSubscriptionSql($now, ['canceled', 'incomplete_expired']);
        [$liveSql, $liveBindings] = $this->liveSubscriptionSql($now, [...self::PAID_STATUSES, 'past_due']);

        match ($filters->status()) {
            SubscriberStatusFilter::All => null,
            SubscriberStatusFilter::Current => $query->where(
                fn (Builder $query) => $query
                    ->whereRaw($inTrial, [$nowString])
                    ->orWhereRaw("exists ($currentSql)", $currentBindings),
            ),
            SubscriberStatusFilter::Trial => $query
                ->whereRaw($inTrial, [$nowString])
                ->whereRaw("not exists ($currentSql)", $currentBindings),
            SubscriberStatusFilter::Active => $query->whereRaw("exists ($paidSql)", $paidBindings),
            SubscriberStatusFilter::PastDue => $query->whereRaw("exists ($pastDueSql)", $pastDueBindings),
            SubscriberStatusFilter::Grace => $query->whereRaw(
                "exists ($graceSql) and not exists ($liveSql)",
                [...$graceBindings, ...$liveBindings],
            ),
            SubscriberStatusFilter::Ended => $query
                ->whereRaw('(users.trial_ends_at is null or users.trial_ends_at <= ?)', [$nowString])
                ->whereRaw("not exists ($currentSql)", $currentBindings),
        };
    }

    /**
     * Narrow to accounts whose current subscription is billed on the chosen
     * plan's Stripe price. "none" means the trial-only or unknown-price rows.
     *
     * @param  Builder<User>  $query
     */
    private function applyPlanFilter(Builder $query, AdminSubscriberFilters $filters, CarbonImmutable $now): void
    {
        $plan = $filters->plan();

        if ($plan === null) {
            return;
        }

        if ($plan === AdminSubscriberFilters::NO_PLAN) {
            $priced = $this->lookup->allPriceIds();

            if ($priced !== []) {
                $query->whereRaw(
                    "not exists (select 1 from subscriptions s where s.user_id = users.id and s.stripe_price in ({$this->placeholders($priced)}) and {$this->liveSql()})",
                    [...$priced, $now->toDateTimeString()],
                );
            }

            return;
        }

        $priceIds = $this->lookup->priceIdsForSlug($plan);

        if ($priceIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereRaw(
            "exists (select 1 from subscriptions s where s.user_id = users.id and s.stripe_price in ({$this->placeholders($priceIds)}) and {$this->liveSql()})",
            [...$priceIds, $now->toDateTimeString()],
        );
    }

    /**
     * The accounts whose first subscription (or generic trial start, when they
     * never paid) falls inside the chosen range.
     *
     * @param  Builder<User>  $query
     */
    private function applySubscribedRange(Builder $query, ?CarbonImmutable $from, ?CarbonImmutable $to): void
    {
        if (! $from instanceof CarbonImmutable && ! $to instanceof CarbonImmutable) {
            return;
        }

        $first = $this->firstSubscribedSql();

        if ($from instanceof CarbonImmutable) {
            $query->whereRaw("($first) >= ?", [$from->toDateTimeString()]);
        }

        if ($to instanceof CarbonImmutable) {
            $query->whereRaw("($first) <= ?", [$to->endOfDay()->toDateTimeString()]);
        }
    }

    /**
     * The bucket of "how long has this account been a subscriber" the admin
     * chose, measured from the same first-subscribed moment.
     *
     * @param  Builder<User>  $query
     */
    private function applyDuration(Builder $query, SubscriberDuration $duration, CarbonImmutable $now): void
    {
        if ($duration === SubscriberDuration::Any) {
            return;
        }

        [$floor, $ceiling] = $duration->bounds($now);
        $first = $this->firstSubscribedSql();

        if ($floor instanceof CarbonImmutable) {
            $query->whereRaw("($first) >= ?", [$floor->toDateTimeString()]);
        }

        if ($ceiling instanceof CarbonImmutable) {
            $query->whereRaw("($first) < ?", [$ceiling->toDateTimeString()]);
        }
    }

    /**
     * The triage switches: only accounts whose figures in this window show
     * income, a net loss, or a refund.
     *
     * @param  Builder<User>  $query
     */
    private function applyTriage(Builder $query, AdminSubscriberFilters $filters, ?CarbonImmutable $from, ?CarbonImmutable $to): void
    {
        $gross = $this->sumSql(self::INCOME_TYPES, $from, $to);
        $outcome = $this->sumSql(self::OUTCOME_TYPES, $from, $to);

        if ($filters->hasIncome()) {
            $query->whereRaw("({$gross[0]}) > 0", $gross[1]);
        }

        if ($filters->netNegative()) {
            $query->whereRaw("({$gross[0]}) - ({$outcome[0]}) < 0", [...$gross[1], ...$outcome[1]]);
        }

        if ($filters->hasRefund()) {
            $query->whereRaw("({$outcome[0]}) > 0", $outcome[1]);
        }
    }

    /**
     * The billing scalars each row shows, beside the account's own columns.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function applySelect(Builder $query, ?CarbonImmutable $from, ?CarbonImmutable $to, CarbonImmutable $now): Builder
    {
        $gross = $this->sumSql(self::INCOME_TYPES, $from, $to);
        $outcome = $this->sumSql(self::OUTCOME_TYPES, $from, $to);
        $fees = $this->sumSql([FinancialTransactionType::StripeFee->value], $from, $to);
        $aiCost = $this->aiCostSql($from, $to);
        $nowString = $now->toDateTimeString();
        $priceSql = $this->effectiveSelectSql('s.stripe_price', $now);

        $select = 'users.*,'.
            "({$gross[0]}) as gross_cents,".
            "({$outcome[0]}) as refund_cents,".
            "({$fees[0]}) as fee_cents,".
            "(({$gross[0]}) - ({$outcome[0]})) as net_cents,".
            "({$aiCost[0]}) as outcome_cents,".
            "(select max(ft.occurred_at) from financial_transactions ft where ft.user_id = users.id and ft.type in ({$this->placeholders(self::INCOME_TYPES)}){$this->rangeSql($from, $to)}) as last_paid_at,".
            "(select ft.amount_cents from financial_transactions ft where ft.user_id = users.id and ft.type in ({$this->placeholders(self::INCOME_TYPES)}){$this->rangeSql($from, $to)} order by ft.occurred_at desc, ft.id desc limit 1) as last_paid_cents,".
            '(select coalesce(sum(cg.credits_remaining), 0) from credit_grants cg where cg.user_id = users.id and cg.expires_at > ?) as credit_balance,'.
            '(select max(cg.expires_at) from credit_grants cg where cg.user_id = users.id and cg.type != ? and cg.expires_at > ?) as period_end_at,'.
            "({$this->firstSubscribedSql()}) as first_subscribed_at,".
            $this->effectiveSelectSql('s.stripe_status', $now).' as sub_stripe_status,'.
            $this->effectiveSelectSql('s.ends_at', $now).' as sub_ends_at,'.
            $this->effectiveSelectSql('s.stripe_price', $now).' as sub_stripe_price,'.
            '(select pp.slug from ('.PlanPriceLookup::PLAN_PRICE_SQL.") pp where pp.price_id = {$priceSql} limit 1) as sub_plan_slug,".
            '(select pp.name from ('.PlanPriceLookup::PLAN_PRICE_SQL.") pp where pp.price_id = {$priceSql} limit 1) as sub_plan_name,".
            '(select p2.name from subscription_plans p2 where p2.slug = users.pending_plan limit 1) as pending_plan_name,'.
            '(select max(u.created_at) from `usage` u where u.user_id = users.id) as last_ai_at';

        $query->selectRaw($select, [
            ...$gross[1],
            ...$outcome[1],
            ...$fees[1],
            ...$gross[1],
            ...$outcome[1],
            ...$aiCost[1],
            ...self::INCOME_TYPES,
            ...$this->rangeBindings($from, $to),
            ...self::INCOME_TYPES,
            ...$this->rangeBindings($from, $to),
            $nowString,
            CreditGrantType::Topup->value,
            $nowString,
        ]);

        return $query;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function applySort(Builder $query, AdminSubscriberFilters $filters): Builder
    {
        return match ($filters->sort()) {
            SubscriberSort::Newest => $query
                ->orderByRaw('first_subscribed_at is null')
                ->orderByDesc('first_subscribed_at')
                ->orderByDesc('users.id'),
            SubscriberSort::Oldest => $query
                ->orderByRaw('first_subscribed_at is null')
                ->orderBy('first_subscribed_at')
                ->orderBy('users.id'),
            SubscriberSort::IncomeHigh => $query->orderByDesc('net_cents')->orderByDesc('users.id'),
            SubscriberSort::IncomeLow => $query->orderBy('net_cents')->orderBy('users.id'),
            SubscriberSort::OutcomeHigh => $query->orderByDesc('outcome_cents')->orderByDesc('users.id'),
            SubscriberSort::OutcomeLow => $query->orderBy('outcome_cents')->orderBy('users.id'),
            SubscriberSort::EndingSoon => $query
                ->orderByRaw('coalesce(sub_ends_at, period_end_at) is null')
                ->orderByRaw('coalesce(sub_ends_at, period_end_at)')
                ->orderBy('users.id'),
            SubscriberSort::RecentAi => $query
                ->orderByRaw('last_ai_at is null')
                ->orderByDesc('last_ai_at')
                ->orderByDesc('users.id'),
        };
    }

    /**
     * A case-insensitive substring of the name or the email, escaped the same
     * way the account list escapes it.
     *
     * @param  Builder<User>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $pattern = SearchText::likePattern($search);

        $query->where(function (Builder $search) use ($pattern): void {
            $search
                ->whereRaw("users.name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("users.email LIKE ? ESCAPE '!'", [$pattern]);
        });
    }

    /**
     * The SUM of the given transaction types inside the chosen window, with
     * its bindings in SQL order.
     *
     * @param  list<string>  $types
     * @return FilterFragment
     */
    private function sumSql(array $types, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        return [
            "select coalesce(sum(ft.amount_cents), 0) from financial_transactions ft where ft.user_id = users.id and ft.type in ({$this->placeholders($types)}){$this->rangeSql($from, $to)}",
            [...$types, ...$this->rangeBindings($from, $to)],
        ];
    }

    /**
     * The AI cost a subscriber caused in the chosen window, in whole cents.
     * The stored charges keep decimal precision; this rounds once at the
     * boundary so the figure matches the rest of the money reporting.
     *
     * @return FilterFragment
     */
    private function aiCostSql(?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        $range = ($from instanceof CarbonImmutable ? ' and u.created_at >= ?' : '')
            .($to instanceof CarbonImmutable ? ' and u.created_at <= ?' : '');

        $bindings = [];

        if ($from instanceof CarbonImmutable) {
            $bindings[] = $from->toDateTimeString();
        }

        if ($to instanceof CarbonImmutable) {
            $bindings[] = $to->endOfDay()->toDateTimeString();
        }

        return [
            "select coalesce(round(sum(u.ai_charge) * 100), 0) from `usage` u where u.user_id = users.id{$range}",
            $bindings,
        ];
    }

    /**
     * One subscription row whose state reads as premium access right now:
     * SubscriberStatus::fromState returns a non-ended status exactly for
     * these rows.
     *
     * @return FilterFragment
     */
    private function currentSubscriptionSql(CarbonImmutable $now): array
    {
        $nowString = $now->toDateTimeString();

        return [
            "select 1 from subscriptions s where s.user_id = users.id and (
                (s.stripe_status in ('active', 'trialing', 'pending', 'past_due') and {$this->liveSql()})
                or (s.stripe_status in ('canceled', 'incomplete_expired') and s.ends_at is not null and s.ends_at > ?)
            )",
            [$nowString, $nowString],
        ];
    }

    /**
     * One subscription row in the given states that has not yet reached its
     * end date.
     *
     * @param  list<string>  $statuses
     * @return FilterFragment
     */
    private function liveSubscriptionSql(CarbonImmutable $now, array $statuses): array
    {
        return [
            "select 1 from subscriptions s where s.user_id = users.id and s.stripe_status in ({$this->placeholders($statuses)}) and {$this->liveSql()}",
            [...$statuses, $now->toDateTimeString()],
        ];
    }

    /**
     * A single column read from the account's effective subscription row.
     *
     * @param  literal-string  $column
     * @return literal-string
     */
    private function effectiveSelectSql(string $column, CarbonImmutable $now): string
    {
        return "(select $column from subscriptions s where s.user_id = users.id {$this->effectiveOrder($now)} limit 1)";
    }

    /** The moment the account first became a subscriber, trial included.
     *
     * @return literal-string
     */
    private function firstSubscribedSql(): string
    {
        return 'coalesce((select min(s.created_at) from subscriptions s where s.user_id = users.id), users.trial_used_at)';
    }

    /** The live-then-most-recent order that picks a row's effective subscription.
     *
     * @return literal-string
     */
    private function effectiveOrder(CarbonImmutable $now): string
    {
        /** @var literal-string $moment */
        $moment = $now->toDateTimeString();

        return "order by (case when s.ends_at is null or s.ends_at > '$moment' then 0 else 1 end), s.created_at desc, s.id desc";
    }

    /**
     * The shared "still running" condition on a subscription row.
     *
     * @return literal-string
     */
    private function liveSql(): string
    {
        return '(s.ends_at is null or s.ends_at > ?)';
    }

    /**
     * @return literal-string
     */
    private function rangeSql(?CarbonImmutable $from, ?CarbonImmutable $to): string
    {
        return ($from instanceof CarbonImmutable ? ' and ft.occurred_at >= ?' : '')
            .($to instanceof CarbonImmutable ? ' and ft.occurred_at <= ?' : '');
    }

    /**
     * @return list<string>
     */
    private function rangeBindings(?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        if (! $from instanceof CarbonImmutable && ! $to instanceof CarbonImmutable) {
            return [];
        }

        $bindings = [];

        if ($from instanceof CarbonImmutable) {
            $bindings[] = $from->toDateTimeString();
        }

        if ($to instanceof CarbonImmutable) {
            $bindings[] = $to->endOfDay()->toDateTimeString();
        }

        return $bindings;
    }

    /**
     * @param  list<string>  $values
     * @return literal-string
     */
    private function placeholders(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }
}
