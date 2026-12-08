<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Setting;
use App\Support\CurrentLearner;
use App\Support\LearnerExport;
use Carbon\CarbonImmutable;

/**
 * The one date the export panel trusts: the last workbook this learner really
 * downloaded. It stays empty until something genuinely succeeds, and never
 * reports another account's export, so the screen cannot show a date the app
 * made up or borrowed.
 */
final readonly class LastExportAt
{
    public function current(): ?CarbonImmutable
    {
        $learnerId = CurrentLearner::id();

        if ($learnerId === null) {
            return null;
        }

        $value = Setting::query()
            ->ownedBy($learnerId)
            ->where('key', LearnerExport::LAST_AT_KEY)
            ->value('value');

        return $value === null || $value === '' ? null : CarbonImmutable::parse($value);
    }
}
