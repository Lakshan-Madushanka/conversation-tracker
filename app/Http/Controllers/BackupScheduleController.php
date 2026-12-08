<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Settings\UpdateBackupSchedule;
use App\Http\Requests\UpdateBackupScheduleRequest;
use App\Support\BackupSchedule;
use Illuminate\Http\RedirectResponse;

/**
 * The on-or-off choice an admin makes for the installation's daily backups.
 *
 * Switching off stops future runs only. It deletes nothing: stored copies stay
 * in the list and leave when retention retires them, exactly as before.
 */
class BackupScheduleController extends Controller
{
    public function update(
        UpdateBackupScheduleRequest $request,
        UpdateBackupSchedule $update,
    ): RedirectResponse {
        $enabled = $request->enabled();
        $update->handle($enabled);

        return redirect()
            ->route('settings.backup')
            ->with(
                'backup_notice',
                $enabled
                    ? 'Automatic daily backups are on. The next run is at '.BackupSchedule::DAILY_AT.' app time.'
                    : 'Automatic daily backups are off. Your stored copies stay available.',
            );
    }
}
