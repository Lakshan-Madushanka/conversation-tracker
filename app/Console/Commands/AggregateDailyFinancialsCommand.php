<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Finance\AggregateDailyFinancials;
use App\Actions\Finance\SnapshotSubscriptionMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Rebuilds one date of the daily finance report.
 *
 * The default is yesterday, which is the day the nightly run closes. Passing
 * --date rebuilds an older day after a late webhook or a rate correction; the
 * action replaces that date's rows rather than editing history.
 */
#[Description('Aggregate one date of financial transactions, usage and credits.')]
#[Signature('finance:aggregate {--date= : The date to rebuild as Y-m-d. Defaults to yesterday.}')]
final class AggregateDailyFinancialsCommand extends Command
{
    public function handle(
        AggregateDailyFinancials $aggregateDailyFinancials,
        SnapshotSubscriptionMetrics $snapshotSubscriptionMetrics,
    ): int {
        $option = $this->option('date');

        try {
            $date = is_string($option) && $option !== ''
                ? CarbonImmutable::parse($option)->startOfDay()
                : CarbonImmutable::yesterday()->startOfDay();
        } catch (Throwable) {
            $this->error('The date must be a valid date, for example 2026-12-12.');

            return self::FAILURE;
        }

        $aggregateDailyFinancials->handle($date);
        $snapshotSubscriptionMetrics->handle($date);

        $this->info('Aggregated financials for '.$date->toDateString().'.');

        return self::SUCCESS;
    }
}
