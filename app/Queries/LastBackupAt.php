<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\SystemSetting;
use Carbon\CarbonImmutable;

/**
 * The one date the backup panel trusts: the last time a whole-database copy
 * was really saved. It stays empty until something genuinely succeeds, so the
 * panel never shows a date the app made up.
 */
final readonly class LastBackupAt
{
    /** The system settings key holding the shared last-backup moment. */
    public const string KEY = 'last_backup_at';

    public function current(): ?CarbonImmutable
    {
        $value = SystemSetting::query()->where('key', self::KEY)->value('value');

        return $value === null ? null : CarbonImmutable::parse($value);
    }
}
