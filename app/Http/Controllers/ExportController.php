<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAudit;
use App\Actions\Exports\BuildExportFile;
use App\Actions\Settings\RecordExportSuccess;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\ExportScope;
use App\Http\Requests\ExportDownloadRequest;
use App\Models\User;
use App\Queries\LastExportAt;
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
 * Downloading hands over a finished workbook and nothing else: a run that
 * cannot produce one leaves the learner waiting honestly rather than pretending.
 *
 * Only the learner's own spreadsheet belongs here. The whole-database copy, its
 * stored history and the daily schedule are the installation's, and live on the
 * admin's backup screen.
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

    public function __invoke(Request $request, LastExportAt $lastExportAt): Response
    {
        return Inertia::render('settings/Export', [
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
            // The learner's own download date, never the installation's backup
            // date: that one belongs to the admin's screen.
            'last_export_at' => $lastExportAt->current()?->toIso8601String(),
            // An export that could not be written comes back here instead of a
            // framework error page, so the learner keeps a way to try again.
            'export_error' => $request->session()->get('export_error'),
            // A download is a browser form post rather than an Inertia visit, so
            // the form carries the session token the CSRF check expects.
            'csrf_token' => $request->session()->token(),
        ]);
    }

    public function download(
        ExportDownloadRequest $request,
        BuildExportFile $build,
        RecordExportSuccess $record,
        RecordAudit $recordAudit,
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

        // Only a workbook that was really written counts as an export, so the
        // learner's own date moves once the file exists rather than when asked.
        $record->handle();

        $user = $request->user();

        if ($user instanceof User) {
            $recordAudit->handle(
                actorType: AuditActorType::User,
                action: AuditAction::DataExported,
                actor: $user,
                subject: $user,
                newValues: [
                    'scope' => $request->scope()->value,
                    'file' => $file['name'],
                    'include_unfinished' => $request->includeUnfinished(),
                    'include_archived' => $request->includeArchived(),
                ],
            );
        }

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
