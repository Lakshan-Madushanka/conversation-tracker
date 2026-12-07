<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Account\PurgeAccount;
use App\Models\User;
use App\Support\AccountDeletionRules;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Permanently removes accounts whose seven-day deletion window has passed.
 *
 * This is the only place that deletes an account. An account inside its
 * window is never touched, so a scheduler that runs late only delays a purge
 * and never runs it early.
 */
#[Description('Permanently remove accounts whose 7-day deletion window has passed.')]
#[Signature('accounts:purge')]
final class PurgeDeletedAccountsCommand extends Command
{
    public function handle(PurgeAccount $purgeAccount): int
    {
        $dueBefore = now()->subDays(AccountDeletionRules::GRACE_DAYS);
        $purged = 0;

        User::query()
            ->whereNotNull('deletion_requested_at')
            ->where('deletion_requested_at', '<=', $dueBefore)
            ->lazyById(100)
            ->each(function (User $user) use ($purgeAccount, &$purged): void {
                $purgeAccount->handle($user);
                $purged++;
            });

        $this->info(sprintf(
            'Permanently removed %d account%s.',
            $purged,
            $purged === 1 ? '' : 's',
        ));

        return self::SUCCESS;
    }
}
