<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\SubscriberPeriod;
use App\Enums\SubscriberStatusFilter;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AdminSubscriberFilters;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use LogicException;

/**
 * The admin overview: one snapshot of how the installation is doing and what
 * needs attention, composed from the queries the detailed screens already own.
 *
 * Every figure uses the same window and the same computation as the screen its
 * link opens. Nothing here reads a learning table: accounts, subscriptions,
 * plans, the nightly statement, credit grants and audit rows only.
 *
 * @phpstan-type Snapshot array{
 *     window: array{period: string, label: string, from: CarbonImmutable, to: CarbonImmutable},
 *     finance: array{mrr_cents: int, active_subscribers: int, on_trial: int, income_cents: int, net_cents: int},
 *     attention: array{past_due: int, grace: int, net_negative: int, negative_margin: int, outstanding_credits: numeric-string},
 *     activity: Collection<int, AuditLog>,
 *     newest_accounts: Collection<int, User>
 * }
 */
final readonly class AdminDashboard
{
    /** The risk list's window for the 30-day link. */
    private const int RISK_DAYS = 30;

    public function __construct(
        private FinanceOverview $finance,
        private AdminSubscribers $directory,
        private FinanceRisk $risk,
        private CreditHealth $creditHealth,
        private AuditLogListing $auditLog,
        private AdminAccounts $accounts,
    ) {}

    /**
     * @return Snapshot
     */
    public function snapshot(CarbonImmutable $now): array
    {
        [$from, $to] = SubscriberPeriod::Last30->window($now)
            ?? throw new LogicException('The last-30-days window must be bounded.');

        $totals = $this->finance->totals($from, $to);
        $subscriptions = $this->finance->currentSubscriptions($now);
        $riskFrom = $now->subDays(self::RISK_DAYS - 1)->startOfDay();

        return [
            'window' => [
                'period' => SubscriberPeriod::Last30->value,
                'label' => SubscriberPeriod::Last30->label(),
                'from' => $from,
                'to' => $to,
            ],
            'finance' => [
                'mrr_cents' => $subscriptions['mrr_cents'],
                'active_subscribers' => $subscriptions['active_subscribers'],
                'on_trial' => $subscriptions['on_trial'],
                'income_cents' => $totals['income_cents'],
                'net_cents' => $totals['net_cents'],
            ],
            'attention' => [
                'past_due' => $this->directory->countMatching(
                    AdminSubscriberFilters::fromArray(['status' => SubscriberStatusFilter::PastDue->value]),
                    $now,
                ),
                'grace' => $this->directory->countMatching(
                    AdminSubscriberFilters::fromArray(['status' => SubscriberStatusFilter::Grace->value]),
                    $now,
                ),
                'net_negative' => $this->directory->countMatching(
                    AdminSubscriberFilters::fromArray([
                        'status' => SubscriberStatusFilter::All->value,
                        'period' => SubscriberPeriod::Last30->value,
                        'net_negative' => '1',
                    ]),
                    $now,
                ),
                'negative_margin' => $this->risk->negativeMarginCount($riskFrom, $now),
                'outstanding_credits' => $this->creditHealth->outstanding(),
            ],
            'activity' => $this->auditLog->recentChanges(),
            'newest_accounts' => $this->accounts->recent(),
        ];
    }
}
