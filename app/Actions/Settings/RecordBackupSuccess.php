<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\SystemSetting;
use App\Queries\LastBackupAt;
use Carbon\CarbonImmutable;

/**
 * Records the moment a whole-database copy was really saved.
 *
 * Callers reach for this only once a file is complete, so a run that failed
 * halfway leaves the shared last-backup date exactly where it was. It writes
 * metadata alone: no account, session, notebook, mark, schedule or review is
 * touched.
 */
final readonly class RecordBackupSuccess
{
    public function handle(?CarbonImmutable $moment = null): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => LastBackupAt::KEY],
            ['value' => ($moment ?? CarbonImmutable::now())->format('Y-m-d H:i:s')],
        );
    }
}
