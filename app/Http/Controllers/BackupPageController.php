<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\BackupScheduleResource;
use App\Http\Resources\DatabaseBackupResource;
use App\Queries\BackupScheduleStatus;
use App\Queries\LastBackupAt;
use App\Queries\StoredDatabaseBackups;
use App\Support\BackupSchedule;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin's whole-database backup: the copies the installation keeps and the
 * schedule that makes them.
 *
 * This is deliberately not the learner's export screen. A copy is the entire
 * database, so it belongs to the installation and to the admins who maintain it;
 * the schedule, the retention limit and the shared last-backup date are read
 * here and written nowhere on this path.
 */
class BackupPageController extends Controller
{
    public function __invoke(
        Request $request,
        LastBackupAt $lastBackupAt,
        StoredDatabaseBackups $storedBackups,
        BackupScheduleStatus $scheduleStatus,
    ): Response {
        return Inertia::render('settings/Backup', [
            'last_backup_at' => $lastBackupAt->current()?->toIso8601String(),
            // A backup is a browser form post too. A failed run comes back here
            // with the calm reason, and this page is the only place that shows
            // it, so a success can never borrow that message.
            'backup_error' => $request->session()->get('backup_error'),
            'backup_notice' => $request->session()->get('backup_notice'),
            // The stored copies, newest first, and the limit the screen states.
            'stored_backups' => array_map(
                fn (array $stored): array => (new DatabaseBackupResource(
                    $stored['backup'],
                    $stored['available'],
                ))->resolve(),
                $storedBackups->list(),
            ),
            'backup_retention_limit' => BackupSchedule::RETAINED_COPIES,
            // The switch and what it is doing, separate from the shared date.
            'backup_schedule' => (new BackupScheduleResource($scheduleStatus->current()))->resolve(),
            // A backup is a browser form post rather than an Inertia visit, so
            // the form carries the session token the CSRF check expects.
            'csrf_token' => $request->session()->token(),
        ]);
    }
}
