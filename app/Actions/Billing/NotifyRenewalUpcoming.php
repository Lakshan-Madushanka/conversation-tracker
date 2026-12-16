<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\BillingEvent;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\BillingNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Subscription;

/**
 * Warns the learner that the renewal invoice about to be finalised will charge.
 *
 * One paid period deserves one warning, not one per webhook delivery, so the
 * cache key carries the subscription and the period the invoice covers and the
 * notice is sent only by the delivery that wins it. A subscription that is
 * trialling, already heading for its end, or being invoiced for nothing has no
 * payment coming, so it is left alone.
 *
 * @phpstan-type InvoiceLine array{
 *     proration?: bool,
 *     period?: array{start?: int, end?: int},
 * }
 */
final readonly class NotifyRenewalUpcoming
{
    /** @param  array<string, mixed>  $invoice */
    public function handle(User $user, array $invoice): void
    {
        $subscription = $user->subscription('default');

        if (! $subscription instanceof Subscription
            || $subscription->ends_at !== null
            || $subscription->onTrial()) {
            return;
        }

        $renewsAt = $this->periodEnd($invoice);
        $amountCents = (int) ($invoice['amount_due'] ?? $invoice['total'] ?? 0);

        if (! $renewsAt instanceof CarbonImmutable || $amountCents <= 0) {
            return;
        }

        $key = 'billing:renewal-upcoming:'.$subscription->getKey().':'.$renewsAt->toDateString();

        if (! Cache::add($key, true, $renewsAt)) {
            return;
        }

        $plan = $user->currentPlan();

        $user->notify(new BillingNotice(
            event: BillingEvent::RenewalUpcoming,
            renewsAt: $renewsAt,
            planName: $plan instanceof SubscriptionPlan ? $plan->name : null,
            amountCents: $amountCents,
        ));
    }

    /**
     * The day the period the invoice covers ends, when the payload says.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function periodEnd(array $invoice): ?CarbonImmutable
    {
        /** @var list<InvoiceLine> $lines */
        $lines = isset($invoice['lines']['data']) && is_array($invoice['lines']['data'])
            ? $invoice['lines']['data']
            : [];

        foreach ($lines as $line) {
            if (($line['proration'] ?? false) === true) {
                continue;
            }

            $end = (int) ($line['period']['end'] ?? 0);

            if ($end > 0) {
                return CarbonImmutable::createFromTimestamp($end);
            }
        }

        $end = (int) ($invoice['period_end'] ?? 0);

        return $end > 0 ? CarbonImmutable::createFromTimestamp($end) : null;
    }
}
