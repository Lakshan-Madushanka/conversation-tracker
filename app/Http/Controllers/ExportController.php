<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Exports\BuildSessionExportFile;
use App\Actions\Settings\RecordBackupSuccess;
use App\Exceptions\SessionExportCellTooLongException;
use App\Queries\LastBackupAt;
use App\Support\SessionExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The export screen and the download it offers.
 *
 * Downloading hands over a finished workbook and nothing else: the shared
 * last-backup date moves only once the file is ready, and a run that cannot
 * produce one says so instead of pretending.
 */
class ExportController extends Controller
{
    /**
     * The marker the screen watches for. A file response cannot carry a
     * message back to the app, so the download itself leaves this behind and
     * the success note waits until the bytes have arrived.
     */
    public const string DONE_COOKIE = 'session_export_done';

    public function __invoke(Request $request, LastBackupAt $lastBackupAt): Response
    {
        return Inertia::render('settings/Export', [
            'last_backup_at' => $lastBackupAt->current()?->toIso8601String(),
            'error' => session('export_error'),
            // A download is a browser form post rather than an Inertia visit, so
            // the form carries the session token the CSRF check expects.
            'csrf_token' => $request->session()->token(),
        ]);
    }

    public function download(
        BuildSessionExportFile $build,
        RecordBackupSuccess $record,
    ): BinaryFileResponse|RedirectResponse {
        try {
            $file = $build->handle();
        } catch (SessionExportCellTooLongException $exception) {
            return redirect()
                ->route('settings.export')
                ->with('export_error', $exception->getMessage());
        }

        $record->handle();

        $response = response()
            ->download($file['path'], $file['name'], ['Content-Type' => SessionExport::MEDIA_TYPE])
            ->deleteFileAfterSend();

        // Readable by the screen on purpose: it is the signal that the browser
        // really received the file, and nothing the learner has to keep.
        $response->headers->setCookie(Cookie::make(
            self::DONE_COOKIE,
            $file['name'],
            0,
            '/settings/export',
            null,
            null,
            false,
        ));

        return $response;
    }
}
