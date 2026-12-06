<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\SystemSetting;
use App\Support\BackupSchedule;
use Carbon\CarbonImmutable;

/**
 * Records that a daily run tried, and whether it produced a stored copy.
 *
 * This is the schedule's own record, separate from the shared last-backup date.
 * A failed attempt is written here so the panel can say the run did not happen
 * while the shared date stays on the last real success.
 */
final readonly class RecordScheduledBackupAttempt
{
    public function handle(bool $succeeded, ?CarbonImmutable $moment = null): void
    {
        $at = ($moment ?? CarbonImmutable::now())->format('Y-m-d H:i:s');

        SystemSetting::query()->updateOrCreate(
            ['key' => BackupSchedule::LAST_ATTEMPT_AT_KEY],
            ['value' => $at],
        );

        SystemSetting::query()->updateOrCreate(
            ['key' => BackupSchedule::LAST_ATTEMPT_SUCCEEDED_KEY],
            ['value' => $succeeded ? '1' : '0'],
        );
    }
}
