<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * The one date the learner trusts: the last time any copy of their data was
 * really saved. It stays empty until something genuinely succeeds, so the
 * panel never shows a date the app made up.
 */
final readonly class LastBackupAt
{
    /** The settings key holding the shared last-backup moment. */
    public const string KEY = 'last_backup_at';

    public function current(): ?CarbonImmutable
    {
        $value = Setting::query()->where('key', self::KEY)->value('value');

        return $value === null ? null : CarbonImmutable::parse($value);
    }
}
