<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\FinancialTransactionType;
use App\Models\CreditGrant;
use App\Models\FinancialTransaction;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Laravel\Cashier\Subscription;

/**
 * Everything the subscriber detail dialog shows about one account.
 *
 * The reads stay inside the billing and identity tables the directory already
 * uses — the money ledger, the credit grants, the subscription rows, and the
 * account's own trial fields. Nothing about the learner's sessions, mistakes
 * or progress is touched. The account's totals come from one aggregate
 * statement; the three timelines are capped so the payload stays small.
 */
final readonly class SubscriberDetail
{
    /** How many ledger rows the dialog lists newest-first. */
    public const int TRANSACTION_LIMIT = 100;

    public function __construct(private PlanPriceLookup $lookup) {}

    /**
     * @return array{
     *     transactions: Collection<int, FinancialTransaction>,
     *     grants: Collection<int, CreditGrant>,
     *     subscriptions: Collection<int, Subscription>,
     *     lifetime: array{gross_cents: int, refund_cents: int, fee_cents: int, net_cents: int},
     *     credit_balance: string,
     *     plans: Collection<int, SubscriptionPlan>,
     *     plans_by_price: Collection<string, SubscriptionPlan>
     * }
     */
    public function for(User $account, CarbonImmutable $now): array
    {
        return [
            'transactions' => FinancialTransaction::query()
                ->where('user_id', $account->id)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(self::TRANSACTION_LIMIT)
                ->get(),
            'grants' => CreditGrant::query()
                ->where('user_id', $account->id)
                ->orderByDesc('expires_at')
                ->orderByDesc('id')
                ->get(),
            'subscriptions' => Subscription::query()
                ->where('user_id', $account->id)
                ->orderByRaw($this->liveFirstOrderSql($now))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(),
            'lifetime' => $this->lifetime($account),
            'credit_balance' => $this->creditBalance($account, $now),
            'plans' => SubscriptionPlan::query()->get(['slug', 'name']),
            'plans_by_price' => $this->lookup->plansByPrice(),
        ];
    }

    /**
     * @return array{gross_cents: int, refund_cents: int, fee_cents: int, net_cents: int}
     */
    private function lifetime(User $account): array
    {
        $row = FinancialTransaction::query()
            ->where('user_id', $account->id)
            ->selectRaw(
                'coalesce(sum(case when type in (?, ?) then amount_cents else 0 end), 0) as gross_cents,'
                .'coalesce(sum(case when type in (?, ?) then amount_cents else 0 end), 0) as refund_cents,'
                .'coalesce(sum(case when type = ? then amount_cents else 0 end), 0) as fee_cents',
                [
                    FinancialTransactionType::SubscriptionPayment->value,
                    FinancialTransactionType::Topup->value,
                    FinancialTransactionType::Refund->value,
                    FinancialTransactionType::Dispute->value,
                    FinancialTransactionType::StripeFee->value,
                ],
            )
            ->first();

        $gross = (int) ($row->gross_cents ?? 0);
        $refunds = (int) ($row->refund_cents ?? 0);

        return [
            'gross_cents' => $gross,
            'refund_cents' => $refunds,
            'fee_cents' => (int) ($row->fee_cents ?? 0),
            'net_cents' => $gross - $refunds,
        ];
    }

    /** The spendable credits right now, clamped at zero like the learner sees. */
    private function creditBalance(User $account, CarbonImmutable $now): string
    {
        /** @var numeric-string $balance */
        $balance = (string) CreditGrant::query()
            ->where('user_id', $account->id)
            ->where('expires_at', '>', $now)
            ->sum('credits_remaining');

        return bccomp($balance, '0', 8) > 0 ? $balance : '0';
    }

    /**
     * The live-then-most-recent order that picks the account's effective
     * subscription row. The moment is inlined because the case expression in
     * ORDER BY is self-generated and paired with no other bindings.
     *
     * @return literal-string
     */
    private function liveFirstOrderSql(CarbonImmutable $now): string
    {
        /** @var literal-string $moment */
        $moment = $now->toDateTimeString();

        return "case when ends_at is null or ends_at > '$moment' then 0 else 1 end";
    }
}
