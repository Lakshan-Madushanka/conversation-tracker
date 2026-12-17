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

/*
 * The account purge. It only touches accounts whose seven-day window has
 * passed, so a switched-off scheduler delays a purge and never runs it early.
 */
Schedule::command('accounts:purge')
    ->dailyAt('03:17')
    ->withoutOverlapping();

/*
 * The day-5 trial notice. The command re-checks the window and whether a
 * notice was already sent, so a missed or repeated run stays harmless.
 */
Schedule::command('billing:notify-trials-ending')
    ->dailyAt('09:00')
    ->withoutOverlapping();

/*
 * The practice reminders. Each learner chooses their own local time, so the
 * evaluator runs every minute; a learner's local day is reserved before
 * sending, making a repeated or overlapping run harmless.
 */
Schedule::command('reminders:send')
    ->everyMinute()
    ->withoutOverlapping();

/*
 * The daily AI pricing sync. It writes only when a published rate actually
 * changed and holds a large jump for admin review, so a repeated run is a
 * no-op rather than a second row.
 */
Schedule::command('ai:sync-pricing')
    ->dailyAt('04:10')
    ->withoutOverlapping();

/*
 * The nightly finance aggregate. It rebuilds yesterday's report rows from the
 * money ledger, usage and credit grants, so a late webhook is reflected by a
 * re-run rather than by editing an aggregate.
 */
Schedule::command('finance:aggregate')
    ->dailyAt('00:20')
    ->withoutOverlapping();

/*
 * The daily Stripe reconciliation. It records the fees Stripe charged, checks
 * the day's income, fees and refunds against the ledger, and alerts the admins
 * when the two views disagree instead of editing history to fit.
 */
Schedule::command('finance:reconcile')
    ->dailyAt('05:10')
    ->withoutOverlapping();

/*
 * The five-minute safety sweep for pending plan price moves. It re-queues
 * plans with subscribers still on a superseded price and no failure marker,
 * recovering lost dispatches while failed plans wait for an admin retry.
 */
Schedule::command('plans:sync-pending-prices')
    ->everyFiveMinutes()
    ->withoutOverlapping();
