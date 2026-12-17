<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Pricing\SyncAiPricing;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Reconciles AI model rates from the provider catalogs.
 *
 * A new rate row is inserted only when a rate actually changed. A jump over
 * the configured guard, or an unavailable catalog, is logged and reported to
 * the admins while every current rate stays in place.
 */
#[Description('Sync AI model pricing from provider catalogs.')]
#[Signature('ai:sync-pricing')]
final class SyncAiPricingCommand extends Command
{
    public function handle(SyncAiPricing $syncAiPricing): int
    {
        $outcome = $syncAiPricing->handle();

        if ($outcome->failed) {
            $this->error('Pricing sync failed: '.($outcome->failure ?? 'unknown reason'));
            $this->line('Current rates are unchanged. Admins have been notified.');

            return self::FAILURE;
        }

        $this->info('Catalog source '.$outcome->version.'.');

        foreach ($outcome->applied as $change) {
            $this->line('Applied: '.$change);
        }

        foreach ($outcome->blocked as $change) {
            $this->warn('Held for review: '.$change);
        }

        if ($outcome->applied === [] && $outcome->blocked === []) {
            $this->info('No rate changed; nothing was written.');
        }

        return self::SUCCESS;
    }
}
