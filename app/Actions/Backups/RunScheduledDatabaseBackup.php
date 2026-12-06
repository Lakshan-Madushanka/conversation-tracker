<?php

declare(strict_types=1);

namespace App\Actions\Backups;

use App\Actions\Settings\RecordBackupSuccess;
use App\Actions\Settings\RecordScheduledBackupAttempt;
use App\Enums\BackupSource;
use App\Exceptions\DatabaseBackupBusyException;
use App\Models\DatabaseBackup;
use App\Models\SystemSetting;
use App\Support\BackupSchedule;

/**
 * One automatic daily run, using the same stored-copy path as a manual backup.
 *
 * A switched-off schedule does nothing at all: it is not a missed run, because
 * the schedule was turned off. When the switch is on, the result is recorded on
 * the schedule's own attempt, and only a real stored copy moves the shared
 * last-backup date.
 */
final readonly class RunScheduledDatabaseBackup
{
    public function __construct(
        private CreateDatabaseBackup $create,
        private RecordBackupSuccess $recordSuccess,
        private RecordScheduledBackupAttempt $recordAttempt,
    ) {}

    public function handle(): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        try {
            $backup = $this->create->handle(BackupSource::Scheduled);
        } catch (DatabaseBackupBusyException) {
            // A run held by another copy has not happened; it is recorded as a
            // failed attempt rather than silently disappearing.
            $backup = null;
        }

        $succeeded = $backup instanceof DatabaseBackup;

        if ($succeeded) {
            $this->recordSuccess->handle();
        }

        $this->recordAttempt->handle($succeeded);

        return $succeeded;
    }

    public function enabled(): bool
    {
        return SystemSetting::query()
            ->where('key', BackupSchedule::ENABLED_KEY)
            ->value('value') === '1';
    }
}
