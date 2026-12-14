<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Finance\ReconcileStripeBalances;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Reconciles one date of the money ledger with Stripe's balance transactions.
 *
 * The default is yesterday, the day the nightly aggregate closes. A difference
 * is printed and mailed to the admins; the command never edits history to make
 * the totals agree.
 */
#[Description('Reconcile financial transactions with Stripe balance transactions.')]
#[Signature('finance:reconcile {--date= : The date to reconcile as Y-m-d. Defaults to yesterday.}')]
final class ReconcileStripeCommand extends Command
{
    public function handle(ReconcileStripeBalances $reconcileStripeBalances): int
    {
        $option = $this->option('date');

        try {
            $date = is_string($option) && $option !== ''
                ? CarbonImmutable::parse($option)->startOfDay()
                : CarbonImmutable::yesterday()->startOfDay();
        } catch (Throwable) {
            $this->error('The date must be a valid date, for example 2026-12-12.');

            return self::FAILURE;
        }

        $outcome = $reconcileStripeBalances->handle($date);

        if ($outcome->failed) {
            $this->error('Reconciliation failed: '.($outcome->failure ?? 'unknown reason'));
            $this->line('Admins have been notified.');

            return self::FAILURE;
        }

        if ($outcome->mismatches !== []) {
            $this->warn('Reconciliation found a difference for '.$date->toDateString().':');

            foreach ($outcome->mismatches as $mismatch) {
                $this->line('- '.$mismatch);
            }

            $this->line('Admins have been notified.');

            return self::FAILURE;
        }

        $this->info('Reconciliation is clean for '.$date->toDateString().'.');

        return self::SUCCESS;
    }
}
