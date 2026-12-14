<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\AiFeature;
use App\Models\CreditGrant;
use App\Models\FinancialTransaction;
use App\Models\Usage;
use App\Models\User;
use App\Support\NumericString;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The learner's own billing and credit history: the balance they hold, the
 * grants behind it, what each AI feature drew, and the money the ledger
 * recorded for them.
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
     *     usage: list<array{feature: AiFeature, credits: numeric-string, calls: int}>,
     *     payments: Collection<int, FinancialTransaction>
     * }
     */
    public function for(User $user): array
    {
        $subscription = $user->subscription('default');

        return [
            'balance' => $this->balance->displayed($user),
            'subscription' => [
                'plan' => $user->currentPlan()?->label(),
                'scheduled_plan' => $user->scheduledPlan()?->label(),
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
            'usage' => $this->usageByFeature($user),
            'payments' => FinancialTransaction::query()
                ->where('user_id', $user->getKey())
                ->latest('occurred_at')
                ->latest('id')
                ->limit(self::RECENT_LIMIT)
                ->get(),
        ];
    }

    /**
     * @return list<array{feature: AiFeature, credits: numeric-string, calls: int}>
     */
    private function usageByFeature(User $user): array
    {
        $credits = [];
        $calls = [];

        Usage::query()
            ->ownedBy($user->getKey())
            ->get(['feature', 'credits_used'])
            ->each(function (Usage $usage) use (&$credits, &$calls): void {
                $key = $usage->feature->value;
                $credits[$key] = bcadd($credits[$key] ?? '0.000000', NumericString::of($usage->credits_used), 6);
                $calls[$key] = ($calls[$key] ?? 0) + 1;
            });

        $rows = [];

        foreach ($credits as $feature => $creditsUsed) {
            $rows[] = [
                'feature' => AiFeature::from($feature),
                'credits' => $creditsUsed,
                'calls' => $calls[$feature] ?? 0,
            ];
        }

        usort($rows, static fn (array $left, array $right): int => bccomp($right['credits'], $left['credits'], 6));

        return $rows;
    }
}
