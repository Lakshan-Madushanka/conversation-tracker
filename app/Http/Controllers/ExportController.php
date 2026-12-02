<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Exports\BuildExportFile;
use App\Actions\Settings\RecordBackupSuccess;
use App\Enums\ExportScope;
use App\Http\Requests\ExportDownloadRequest;
use App\Http\Resources\BackupScheduleResource;
use App\Http\Resources\DatabaseBackupResource;
use App\Queries\BackupScheduleStatus;
use App\Queries\LastBackupAt;
use App\Queries\StoredDatabaseBackups;
use App\Support\BackupSchedule;
use App\Support\ExportWorkbook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * The export screen and the download it offers.
 *
 * Downloading hands over a finished workbook and nothing else: the shared
 * last-backup date moves only once the file is ready, and a run that cannot
 * produce one leaves the learner waiting honestly rather than pretending.
 *
 * The same screen lists the stored database copies and the daily schedule, so
 * both backup paths share one place and one honest last-backup date.
 *
 * The learner chooses how much of their saving a file covers, so the request
 * that names no scope never reaches the writer.
 */
class ExportController extends Controller
{
    /**
     * The marker the screen watches for. A file response cannot carry a
     * message back to the app, so the download itself leaves this behind and
     * the success note waits until the bytes have arrived.
     */
    public const string DONE_COOKIE = 'session_export_done';

    public function __invoke(
        Request $request,
        LastBackupAt $lastBackupAt,
        StoredDatabaseBackups $storedBackups,
        BackupScheduleStatus $scheduleStatus,
    ): Response {
        return Inertia::render('settings/Export', [
            'last_backup_at' => $lastBackupAt->current()?->toIso8601String(),
            // The screen offers exactly the choices the download accepts, so a
            // scope can never be asked for that the file cannot honour. Every
            // scope carries the copy its file will state, so the panel and the
            // workbook cannot promise different things.
            'scopes' => array_map(fn (ExportScope $scope): array => [
                'value' => $scope->value,
                'label' => $scope->label(),
                'group' => $scope->group(),
                'supports_session_state_options' => $scope->supportsSessionStateOptions(),
                'coverage' => $scope->coverageByState(),
            ], ExportScope::cases()),
            // A database backup is a browser form post too. A failed run comes
            // back here with the calm reason, and this page is the only place
            // that shows it, so a success can never borrow that message.
            'backup_error' => $request->session()->get('backup_error'),
            'backup_notice' => $request->session()->get('backup_notice'),
            // An export that could not be written comes back here instead of a
            // framework error page, so the learner keeps a way to try again.
            'export_error' => $request->session()->get('export_error'),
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
            // A download is a browser form post rather than an Inertia visit, so
            // the form carries the session token the CSRF check expects.
            'csrf_token' => $request->session()->token(),
        ]);
    }

    public function download(
        ExportDownloadRequest $request,
        BuildExportFile $build,
        RecordBackupSuccess $record,
    ): BinaryFileResponse|RedirectResponse {
        try {
            $file = $build->handle(
                $request->scope(),
                includeUnfinished: $request->includeUnfinished(),
                includeArchived: $request->includeArchived(),
            );
        } catch (Throwable $exception) {
            report($exception);

            return redirect()
                ->route('settings.export')
                ->with('export_error', 'We could not create your export, so nothing was saved. Try again.');
        }

        $record->handle();

        $response = response()
            ->download($file['path'], $file['name'], ['Content-Type' => ExportWorkbook::MEDIA_TYPE])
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
