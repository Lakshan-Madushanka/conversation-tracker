<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\CreditGrant;
use App\Models\FinancialTransaction;
use App\Models\Usage;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The learner's own billing and credit history: the balance they hold, the
 * grants behind it, each AI call they spent credits on, and the money the
 * ledger recorded for them.
 *
 * Every read is scoped to one account, and the money rows are the same
 * `financial_transactions` the reports use, so the learner's history and the
 * operator's ledger can never disagree.
 */
final readonly class BillingHistory
{
    private const int RECENT_LIMIT = 25;

    public function __construct(private CreditBalance $balance) {}

    /**
     * @return array{
     *     balance: numeric-string,
     *     subscription: array{
     *         plan: string|null,
     *         scheduled_plan: string|null,
     *         subscribed: bool,
     *         on_trial: bool,
     *         trial_ends_at: CarbonInterface|null,
     *         ends_at: CarbonInterface|null,
     *         on_grace_period: bool
     *     },
     *     grants: Collection<int, CreditGrant>,
     *     usage: Collection<int, Usage>,
     *     payments: Collection<int, FinancialTransaction>
     * }
     */
    public function for(User $user): array
    {
        $subscription = $user->subscription('default');

        return [
            'balance' => $this->balance->displayed($user),
            'subscription' => [
                'plan' => $user->currentPlan()?->name,
                'scheduled_plan' => $user->scheduledPlan()?->name,
                'subscribed' => $user->subscribed('default'),
                'on_trial' => $user->onGenericTrial(),
                'trial_ends_at' => $user->trial_ends_at,
                'ends_at' => $subscription?->ends_at,
                'on_grace_period' => $subscription?->onGracePeriod() ?? false,
            ],
            'grants' => CreditGrant::query()
                ->ownedBy($user->getKey())
                ->latest('id')
                ->limit(self::RECENT_LIMIT)
                ->get(),
            'usage' => Usage::query()
                ->ownedBy($user->getKey())
                ->latest('created_at')
                ->latest('id')
                ->limit(self::RECENT_LIMIT)
                ->get(['id', 'feature', 'credits_used', 'created_at']),
            'payments' => FinancialTransaction::query()
                ->where('user_id', $user->getKey())
                ->latest('occurred_at')
                ->latest('id')
                ->limit(self::RECENT_LIMIT)
                ->get(),
        ];
    }
}
