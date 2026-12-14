<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\FinancialTransactionType;
use App\Enums\UserRole;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Notifications\ReconciliationAlert;
use App\Support\ReconciliationOutcome;
use App\Support\StripeBalance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Compares one day of the money ledger with Stripe's balance transactions.
 *
 * Stripe is the cash truth: its charge, refund and fee movements for the day
 * must match the income, refunds and fees the app stored. Stripe fees are not
 * carried by any webhook, so a missing fee row is written here from the
 * balance transaction itself. Any other difference is reported to the admins
 * and audited; history is never edited to make a total agree.
 */
final readonly class ReconcileStripeBalances
{
    public function __construct(
        private StripeBalance $stripeBalance,
        private RecordFinancialTransaction $record,
        private RecordAudit $recordAudit,
    ) {}

    public function handle(CarbonImmutable $date): ReconciliationOutcome
    {
        $day = $date->startOfDay();
        $from = $day;
        $to = $day->addDay();

        try {
            $transactions = $this->stripeBalance->transactions($from, $to);
        } catch (Throwable $exception) {
            return $this->fail('Stripe could not be reached: '.$exception->getMessage());
        }

        $stripeIncome = 0;
        $stripeFees = 0;
        $stripeRefunds = 0;

        foreach ($transactions as $transaction) {
            $type = $transaction['type'] ?? null;
            $amount = isset($transaction['amount']) ? (int) $transaction['amount'] : 0;

            if ($type === 'charge') {
                $stripeIncome += max(0, $amount);
                $stripeFees += abs((int) ($transaction['fee'] ?? 0));
                $this->recordFee($transaction, $day);
            } elseif ($type === 'refund') {
                $stripeRefunds += abs($amount);
            }
        }

        $recordedIncome = $this->recorded(
            $from,
            $to,
            [FinancialTransactionType::SubscriptionPayment, FinancialTransactionType::Topup],
        );
        $recordedRefunds = $this->recorded($from, $to, [FinancialTransactionType::Refund]);
        $recordedFees = $this->recorded($from, $to, [FinancialTransactionType::StripeFee]);

        $mismatches = [];

        if ($stripeIncome !== $recordedIncome) {
            $mismatches[] = "Income: Stripe {$stripeIncome} cents, ledger {$recordedIncome} cents.";
        }

        if ($stripeRefunds !== $recordedRefunds) {
            $mismatches[] = "Refunds: Stripe {$stripeRefunds} cents, ledger {$recordedRefunds} cents.";
        }

        if ($stripeFees !== $recordedFees) {
            $mismatches[] = "Stripe fees: Stripe {$stripeFees} cents, ledger {$recordedFees} cents.";
        }

        $outcome = new ReconciliationOutcome(
            stripeIncomeCents: $stripeIncome,
            stripeFeeCents: $stripeFees,
            stripeRefundCents: $stripeRefunds,
            recordedIncomeCents: $recordedIncome,
            recordedFeeCents: $recordedFees,
            recordedRefundCents: $recordedRefunds,
            mismatches: $mismatches,
        );

        $this->recordOutcome($day, $outcome);

        if ($mismatches !== []) {
            Log::warning('Stripe reconciliation found differences.', [
                'date' => $day->toDateString(),
                'mismatches' => $mismatches,
            ]);

            $this->notifyAdmins(new ReconciliationAlert(mismatches: $mismatches));
        }

        return $outcome;
    }

    /**
     * @param  array<string, mixed>  $transaction
     */
    private function recordFee(array $transaction, CarbonImmutable $day): void
    {
        $fee = abs((int) ($transaction['fee'] ?? 0));
        $reference = isset($transaction['id']) && is_string($transaction['id']) ? $transaction['id'] : null;

        if ($fee === 0 || $reference === null) {
            return;
        }

        $occurredAt = isset($transaction['created'])
            ? CarbonImmutable::createFromTimestamp((int) $transaction['created'])
            : $day;

        $this->record->handle(
            type: FinancialTransactionType::StripeFee,
            amountCents: $fee,
            stripeRef: $reference,
            occurredAt: $occurredAt,
            meta: array_filter([
                'source' => isset($transaction['source']) && is_string($transaction['source'])
                    ? $transaction['source']
                    : null,
                'description' => isset($transaction['description']) && is_string($transaction['description'])
                    ? $transaction['description']
                    : null,
            ], static fn (mixed $value): bool => $value !== null),
        );
    }

    /**
     * @param  list<FinancialTransactionType>  $types
     */
    private function recorded(CarbonImmutable $from, CarbonImmutable $to, array $types): int
    {
        return (int) FinancialTransaction::query()
            ->whereBetween('occurred_at', [$from, $to])
            ->whereIn('type', array_map(static fn (FinancialTransactionType $type): string => $type->value, $types))
            ->sum('amount_cents');
    }

    private function recordOutcome(CarbonImmutable $day, ReconciliationOutcome $outcome): void
    {
        $this->recordAudit->handle(
            actorType: AuditActorType::System,
            action: $outcome->mismatches === []
                ? AuditAction::FinanceReconciliation
                : AuditAction::FinanceReconciliationMismatch,
            newValues: [
                'date' => $day->toDateString(),
                'stripe_income_cents' => $outcome->stripeIncomeCents,
                'recorded_income_cents' => $outcome->recordedIncomeCents,
                'stripe_fee_cents' => $outcome->stripeFeeCents,
                'recorded_fee_cents' => $outcome->recordedFeeCents,
                'stripe_refund_cents' => $outcome->stripeRefundCents,
                'recorded_refund_cents' => $outcome->recordedRefundCents,
                'mismatches' => $outcome->mismatches,
            ],
        );
    }

    private function fail(string $reason): ReconciliationOutcome
    {
        Log::error('Stripe reconciliation failed: '.$reason);

        $this->notifyAdmins(new ReconciliationAlert(failure: $reason));

        $this->recordAudit->handle(
            actorType: AuditActorType::System,
            action: AuditAction::FinanceReconciliationMismatch,
            newValues: ['failure' => $reason],
        );

        return new ReconciliationOutcome(failed: true, failure: $reason);
    }

    private function notifyAdmins(ReconciliationAlert $alert): void
    {
        User::query()
            ->where('role', UserRole::Admin->value)
            ->get()
            ->each(function (User $admin) use ($alert): void {
                $admin->notify($alert);
            });
    }
}
