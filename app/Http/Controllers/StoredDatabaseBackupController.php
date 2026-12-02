<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Backups\DeleteStoredBackup;
use App\Models\DatabaseBackup;
use App\Support\StoredBackupDownload;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * A stored database copy reached through its own UUID.
 *
 * The file sits on the private disk and is never linked directly, so this route
 * is the only door. A copy whose file has gone missing is not offered as a
 * download: the link answers honestly instead of failing halfway.
 */
class StoredDatabaseBackupController extends Controller
{
    public function download(DatabaseBackup $backup): BinaryFileResponse|RedirectResponse
    {
        $temporary = StoredBackupDownload::prepare($backup);

        if ($temporary === null) {
            return redirect()
                ->route('settings.export')
                ->with('backup_error', 'That stored copy is no longer available on this server.');
        }

        return response()
            ->download($temporary, basename($backup->file_name), ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    public function destroy(DatabaseBackup $backup, DeleteStoredBackup $delete): RedirectResponse
    {
        $removed = $delete->handle($backup);

        return redirect()
            ->route('settings.export')
            ->with(
                $removed ? 'backup_notice' : 'backup_error',
                $removed
                    ? 'The stored copy was removed.'
                    : 'We could not remove that stored copy. It is still on the server.',
            );
    }
}
