<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Backups\CreateDatabaseBackup;
use App\Actions\Settings\RecordBackupSuccess;
use App\Exceptions\DatabaseBackupBusyException;
use App\Models\DatabaseBackup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * One on-demand database backup: made, stored privately, then handed over.
 *
 * This is deliberately not the spreadsheet export. It has no scope, because a
 * partial database cannot restore the app, and it is stored on the server as
 * well as downloaded. A run that cannot produce a verified archive stores
 * nothing, records nothing, and says so calmly.
 */
class DatabaseBackupController extends Controller
{
    /**
     * The marker the panel watches for. A file response cannot carry a message
     * back to the app, so the successful download leaves this behind and the
     * confirmation waits until the bytes have arrived.
     */
    public const string DONE_COOKIE = 'database_backup_done';

    public function store(
        Request $request,
        CreateDatabaseBackup $create,
        RecordBackupSuccess $record,
    ): BinaryFileResponse|RedirectResponse {
        try {
            // The admin who pressed the button is recorded on the copy. The route's
            // admin middleware is what decides whether they get here at all, so
            // this names who asked rather than whether they may.
            $backup = $create->handle(createdBy: $request->user()?->id);
        } catch (DatabaseBackupBusyException) {
            return redirect()
                ->route('settings.backup')
                ->with('backup_error', 'A database backup is already running. Nothing was changed on the server; try again when it finishes.');
        }

        if (! $backup instanceof DatabaseBackup) {
            return redirect()
                ->route('settings.backup')
                ->with('backup_error', 'We could not create a database backup, so nothing was saved. Try again.');
        }

        // Only a stored, verified copy counts as a backup.
        $record->handle();

        $response = response()->download(
            Storage::disk($backup->disk)->path($backup->path),
            $backup->file_name,
            ['Content-Type' => 'application/zip'],
        );

        // Readable by the screen on purpose: it is the signal that the browser
        // really received the file, and nothing the learner has to keep.
        $response->headers->setCookie(Cookie::make(
            self::DONE_COOKIE,
            $backup->file_name,
            0,
            '/settings/backup',
            null,
            null,
            false,
        ));

        return $response;
    }
}
