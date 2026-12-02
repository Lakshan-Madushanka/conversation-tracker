<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Backups\RunScheduledDatabaseBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The one scheduled run registered in routes/console.php.
 *
 * The schedule decides when this is called; the learner's switch decides
 * whether it does anything. A switched-off schedule is a calm no-op, and a run
 * that cannot store a copy reports failure without pretending a backup exists.
 */
#[Signature('backup:database-daily')]
#[Description('Create the automatic daily database backup when it is switched on.')]
class RunDailyDatabaseBackupCommand extends Command
{
    public function handle(RunScheduledDatabaseBackup $run): int
    {
        if (! $run->enabled()) {
            $this->info('Automatic daily backups are off.');

            return self::SUCCESS;
        }

        if ($run->handle()) {
            $this->info('The daily database backup was stored.');

            return self::SUCCESS;
        }

        $this->error('The daily database backup could not be created. Nothing was stored.');

        return self::FAILURE;
    }
}
