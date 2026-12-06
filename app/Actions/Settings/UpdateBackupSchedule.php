<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\SystemSetting;
use App\Support\BackupSchedule;
use Carbon\CarbonImmutable;

/**
 * Turns the installation's automatic daily database backups on or off.
 *
 * Switching on records the moment it happened so the panel can name the next
 * run without pretending one already happened. Switching off writes only the
 * switch: every stored copy stays on the disk until retention removes it, which
 * is a separate, older copy and not this choice.
 */
final readonly class UpdateBackupSchedule
{
    public function handle(bool $enabled): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => BackupSchedule::ENABLED_KEY],
            ['value' => $enabled ? '1' : '0'],
        );

        if ($enabled) {
            SystemSetting::query()->updateOrCreate(
                ['key' => BackupSchedule::ENABLED_AT_KEY],
                ['value' => CarbonImmutable::now()->format('Y-m-d H:i:s')],
            );
        }
    }
}
