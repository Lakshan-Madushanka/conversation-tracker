<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\Setting;
use App\Support\CurrentLearner;
use App\Support\LearnerExport;
use Carbon\CarbonImmutable;

/**
 * Records the moment one learner really received a workbook.
 *
 * Callers reach for this only once a file is handed over, so a run that failed
 * halfway leaves the account's last-export date exactly where it was. It writes
 * one settings row for this learner: no learning data, another account, and
 * nothing about the installation's whole-database copies.
 */
final readonly class RecordExportSuccess
{
    public function handle(?CarbonImmutable $moment = null): void
    {
        Setting::query()->updateOrCreate(
            ['user_id' => CurrentLearner::requireId(), 'key' => LearnerExport::LAST_AT_KEY],
            ['value' => ($moment ?? CarbonImmutable::now())->format('Y-m-d H:i:s')],
        );
    }
}
