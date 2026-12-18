<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Enums\FinancialTransactionType;
use App\Models\FinancialTransaction;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\StripeInvoiceLine;
use Carbon\CarbonImmutable;

/**
 * Records the subscription revenue an invoice paid.
 *
 * The invoice is billed for a period, and the period is stored on the row so
 * the nightly aggregation can accrue income across it. The invoice id is the
 * Stripe reference, so a replayed delivery finds the row and writes nothing.
 *
 * @phpstan-type InvoiceLine array{
 *     price?: array{id?: string}|null,
 *     pricing?: array{price_details?: array{price?: string}|null}|null,
 *     parent?: array{subscription_item_details?: array{proration?: bool}|null}|null,
 *     proration?: bool,
 *     period?: array{start?: int, end?: int},
 * }
 */
final readonly class RecordInvoicePayment
{
    public function __construct(private RecordFinancialTransaction $record) {}

    /** @param  array<string, mixed>  $invoice */
    public function handle(User $user, array $invoice): ?FinancialTransaction
    {
        $invoiceId = isset($invoice['id']) && is_string($invoice['id']) ? $invoice['id'] : null;
        $amountCents = isset($invoice['amount_paid']) ? (int) $invoice['amount_paid'] : 0;

        if ($invoiceId === null || $amountCents <= 0) {
            return null;
        }

        /** @var list<InvoiceLine> $lines */
        $lines = isset($invoice['lines']['data']) && is_array($invoice['lines']['data'])
            ? $invoice['lines']['data']
            : [];

        $plan = SubscriptionPlan::forStripePriceId($this->subscriptionPriceId($lines));
        [$periodStart, $periodEnd] = $this->period($invoice, $lines);

        return $this->record->handle(
            type: FinancialTransactionType::SubscriptionPayment,
            amountCents: $amountCents,
            stripeRef: $invoiceId,
            user: $user,
            plan: $plan?->slug,
            meta: array_filter([
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'billing_reason' => isset($invoice['billing_reason']) && is_string($invoice['billing_reason'])
                    ? $invoice['billing_reason']
                    : null,
                'charge_id' => isset($invoice['charge']) && is_string($invoice['charge']) ? $invoice['charge'] : null,
                'payment_intent' => isset($invoice['payment_intent']) && is_string($invoice['payment_intent'])
                    ? $invoice['payment_intent']
                    : null,
            ], static fn (mixed $value): bool => $value !== null),
        );
    }

    /**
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
     * The window the payment actually covers.
     *
     * An upgrade invoice carries the prorated remainder on the new plan's
     * line, whose period starts at the upgrade rather than at the original
     * period start, so the line wins over the invoice when both are present.
     *
     * @param  array<string, mixed>  $invoice
     * @param  list<InvoiceLine>  $lines
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(array $invoice, array $lines): array
    {
        $start = 0;
        $end = 0;

        foreach ($lines as $line) {
            if (StripeInvoiceLine::isProration($line)) {
                continue;
            }

            $start = (int) ($line['period']['start'] ?? 0);
            $end = (int) ($line['period']['end'] ?? 0);

            if ($start > 0 && $end > $start) {
                break;
            }
        }

        if ($start <= 0 || $end <= $start) {
            $start = isset($invoice['period_start']) ? (int) $invoice['period_start'] : 0;
            $end = isset($invoice['period_end']) ? (int) $invoice['period_end'] : 0;
        }

        if ($start <= 0 || $end <= $start) {
            $today = CarbonImmutable::now()->startOfDay();

            return [$today, $today->addDay()];
        }

        return [
            CarbonImmutable::createFromTimestamp($start)->startOfDay(),
            CarbonImmutable::createFromTimestamp($end)->startOfDay(),
        ];
    }
}
