<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\CreditGrantType;
use App\Models\CreditGrant;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\StripeInvoiceLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Grants the credits a paid invoice earned, from the invoice's own lines.
 *
 * A new or renewed subscription period replaces the old one outright: trial
 * and plan grants expire (subscribing during the trial forfeits what is left)
 * and the period's credits are granted for the length of the period. An
 * upgrade keeps the period already paid for and adds only the prorated
 * difference. Anything the app cannot price honestly — an unknown plan, a
 * manual invoice — grants nothing rather than guessing.
 *
 * The invoice id is the grant's Stripe reference, so a replayed webhook cannot
 * fund a period twice.
 *
 * @phpstan-type InvoiceLine array{
 *     price?: array{id?: string}|null,
 *     pricing?: array{price_details?: array{price?: string}|null}|null,
 *     parent?: array{subscription_item_details?: array{proration?: bool}|null}|null,
 *     proration?: bool,
 *     period?: array{start?: int, end?: int},
 * }
 */
final readonly class GrantInvoiceCredits
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param  array<string, mixed>  $invoice */
    public function handle(User $user, array $invoice): void
    {
        $invoiceId = isset($invoice['id']) && is_string($invoice['id'])
            ? $invoice['id']
            : null;

        if ($invoiceId === null) {
            return;
        }

        $alreadyGranted = CreditGrant::query()
            ->where('type', CreditGrantType::Plan)
            ->where('stripe_ref', $invoiceId)
            ->exists();

        if ($alreadyGranted) {
            return;
        }

        /** @var list<InvoiceLine> $lines */
        $lines = isset($invoice['lines']['data']) && is_array($invoice['lines']['data'])
            ? $invoice['lines']['data']
            : [];

        $plan = SubscriptionPlan::forStripePriceId($this->subscriptionPriceId($lines));

        if (! $plan instanceof SubscriptionPlan) {
            return;
        }

        $periodEnd = $this->periodEnd($user, $lines);
        $reason = isset($invoice['billing_reason']) && is_string($invoice['billing_reason'])
            ? $invoice['billing_reason']
            : '';

        if (in_array($reason, ['upgrade', 'subscription_update'], true)) {
            $this->grantUpgradeDifference($user, $plan, $lines, $invoiceId, $periodEnd);

            return;
        }

        if (! in_array($reason, ['subscription_create', 'subscription_cycle'], true)) {
            return;
        }

        DB::transaction(function () use ($user, $plan, $invoiceId, $periodEnd): void {
            $this->expireAllowance($user);

            $grant = CreditGrant::query()->forceCreate([
                'user_id' => $user->getKey(),
                'type' => CreditGrantType::Plan,
                'credits' => (string) $plan->credits,
                'credits_remaining' => (string) $plan->credits,
                'credit_value' => $plan->credit_value,
                'stripe_ref' => $invoiceId,
                'expires_at' => $periodEnd,
            ]);

            $this->auditGrant($grant);
        });
    }

    /**
     * The prorated difference of an upgrade. The old plan is named by the
     * proration lines; the difference is scaled by how much of the period the
     * paid upgrade covers.
     *
     * @param  list<InvoiceLine>  $lines
     */
    private function grantUpgradeDifference(
        User $user,
        SubscriptionPlan $newPlan,
        array $lines,
        string $invoiceId,
        CarbonImmutable $periodEnd,
    ): void {
        $oldPlan = SubscriptionPlan::forStripePriceId($this->proratedPriceId($lines));

        if (! $oldPlan instanceof SubscriptionPlan || ! $newPlan->isUpgradeFrom($oldPlan)) {
            return;
        }

        $difference = $newPlan->credits - $oldPlan->credits;

        if ($difference <= 0) {
            return;
        }

        $credits = (int) ceil($difference * $this->coveredFraction($lines));

        if ($credits <= 0) {
            return;
        }

        $grant = CreditGrant::query()->forceCreate([
            'user_id' => $user->getKey(),
            'type' => CreditGrantType::Plan,
            'credits' => (string) $credits,
            'credits_remaining' => (string) $credits,
            'credit_value' => $newPlan->credit_value,
            'stripe_ref' => $invoiceId,
            'expires_at' => $periodEnd,
        ]);

        $this->auditGrant($grant);
    }

    private function auditGrant(CreditGrant $grant): void
    {
        $this->recordAudit->handle(
            actorType: AuditActorType::Stripe,
            action: AuditAction::CreditGranted,
            subject: $grant,
            newValues: [
                'type' => CreditGrantType::Plan->value,
                'credits' => $grant->credits,
                'credit_value' => $grant->credit_value,
                'stripe_ref' => $grant->stripe_ref,
                'expires_at' => $grant->expires_at->toIso8601String(),
            ],
        );
    }

    /**
     * Trial and plan credits are the period's allowance: a new period (or a
     * subscription ending the trial) replaces them at once. Top-ups were bought
     * outright and are left alone.
     */
    private function expireAllowance(User $user): void
    {
        CreditGrant::query()
            ->ownedBy($user->getKey())
            ->where(fn ($query) => $query
                ->where('type', CreditGrantType::Trial)
                ->orWhere('type', CreditGrantType::Plan))
            ->where('expires_at', '>', now())
            ->update(['expires_at' => now(), 'updated_at' => now()]);
    }

    /**
     * The price of the non-proration line — the subscription itself, which
     * says which plan the period was bought on.
     *
     * @param  list<InvoiceLine>  $lines
     */
    private function subscriptionPriceId(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (StripeInvoiceLine::isProration($line)) {
                continue;
            }

            $priceId = StripeInvoiceLine::priceId($line);

            if (is_string($priceId) && $priceId !== '') {
                return $priceId;
            }
        }

        return null;
    }

    /**
     * The price the proration credits come from — the plan being left.
     *
     * @param  list<InvoiceLine>  $lines
     */
    private function proratedPriceId(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (! StripeInvoiceLine::isProration($line)) {
                continue;
            }

            $priceId = StripeInvoiceLine::priceId($line);

            if (is_string($priceId) && $priceId !== '') {
                return $priceId;
            }
        }

        return null;
    }

    /**
     * How much of the billing period the upgrade covers, as a fraction, read
     * only from the invoice: the subscription line's window over the span from
     * the proration line's start (where the paid period began) to the new
     * period's end.
     *
     * @param  list<InvoiceLine>  $lines
     */
    private function coveredFraction(array $lines): float
    {
        $prorationStart = null;
        $covered = null;

        foreach ($lines as $line) {
            $start = (int) ($line['period']['start'] ?? 0);
            $end = (int) ($line['period']['end'] ?? 0);

            if (StripeInvoiceLine::isProration($line)) {
                if ($start > 0 && ($prorationStart === null || $start < $prorationStart)) {
                    $prorationStart = $start;
                }

                continue;
            }

            if ($end > $start && $covered === null) {
                $covered = [$start, $end];
            }
        }

        if ($covered === null || $prorationStart === null) {
            return 1.0;
        }

        $span = $covered[1] - $prorationStart;

        if ($span <= 0) {
            return 1.0;
        }

        return min(1.0, max(0.0, ($covered[1] - $covered[0]) / $span));
    }

    /**
     * @param  list<InvoiceLine>  $lines
     */
    private function periodEnd(User $user, array $lines): CarbonImmutable
    {
        foreach ($lines as $line) {
            if (StripeInvoiceLine::isProration($line)) {
                continue;
            }

            $end = (int) ($line['period']['end'] ?? 0);

            if ($end > 0) {
                return CarbonImmutable::createFromTimestamp($end);
            }
        }

        if ($user->trial_ends_at !== null) {
            return CarbonImmutable::instance($user->trial_ends_at);
        }

        return CarbonImmutable::now()->addMonth();
    }
}
