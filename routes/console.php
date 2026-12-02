<?php

declare(strict_types=1);

use App\Support\BackupSchedule;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * The learner's automatic daily backup. The command checks the switch itself, so
 * a switched-off schedule is a no-op rather than a missed run. Overlapping is
 * prevented so two close runs cannot race over the same stored copies.
 */
Schedule::command('backup:database-daily')
    ->dailyAt(BackupSchedule::DAILY_AT)
    ->withoutOverlapping();
