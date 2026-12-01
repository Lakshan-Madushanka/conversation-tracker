<?php

declare(strict_types=1);

namespace App\Actions\Exports;

use App\Enums\ExportScope;
use App\Queries\CollectionExportRows;
use App\Queries\NotebookExportRows;
use App\Queries\ReviewExportRows;
use App\Queries\SessionExportRows;
use App\Support\CollectionExport;
use App\Support\ExportWorkbook;
use App\Support\LearnerDay;
use App\Support\NotebookExport;
use App\Support\ReviewExport;
use App\Support\SessionExport;
use Generator;
use Illuminate\Support\Facades\File;
use LogicException;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Writes what one scope covers into a real workbook and hands back the file.
 *
 * The workbook is finished in a private temporary copy before anything is sent,
 * because a half-written spreadsheet would look like a backup the learner
 * cannot open. A run that fails partway deletes its own file, so nothing
 * incomplete is ever offered and nothing is left on the server: unlike a
 * database backup, an export is produced on request and not kept.
 *
 * The scope and the session states decide which sheets exist and what the
 * Export info sheet promises, so the file the learner keeps says the same thing
 * the button did.
 */
final readonly class BuildExportFile
{
    public function __construct(
        private SessionExportRows $sessions,
        private NotebookExportRows $notebooks,
        private ReviewExportRows $reviews,
        private CollectionExportRows $collection,
        private LearnerDay $day,
    ) {}

    /**
     * @return array{path: string, name: string}
     */
    public function handle(
        ExportScope $scope,
        bool $includeUnfinished = false,
        bool $includeArchived = false,
    ): array {
        $today = $this->day->now()->format('Y-m-d');
        $name = $scope->fileName(
            $today,
            includeUnfinished: $includeUnfinished,
            includeArchived: $includeArchived,
        );
        $path = $this->temporaryPath();
        $header = new Style(fontBold: true);

        $writer = new Writer;
        $complete = false;

        try {
            $writer->openToFile($path);

            $this->writeInfoSheet(
                $writer,
                $header,
                $scope,
                $name,
                $today,
                $includeUnfinished,
                $includeArchived,
            );

            if ($scope->isCollection()) {
                $tab = $scope->collectionTab()
                    ?? throw new LogicException('A collection export must name its collection.');

                $this->writeSheet(
                    $writer,
                    $header,
                    ExportWorkbook::COLLECTION_SHEET,
                    CollectionExport::headers(),
                    $this->collection->items(
                        $tab->feedbackType(),
                        includeUnfinished: $includeUnfinished,
                        includeArchived: $includeArchived,
                    ),
                    2,
                );
            } else {
                $this->writeSheet($writer, $header, ExportWorkbook::SESSIONS_SHEET, SessionExport::sessionHeaders(), $this->sessions->sessionRows(), 0);
                $this->writeSheet($writer, $header, ExportWorkbook::FEEDBACK_SHEET, SessionExport::feedbackHeaders(), $this->sessions->feedbackRows(), 0);

                if ($scope->includesNotebookSheets()) {
                    $this->writeSheet($writer, $header, ExportWorkbook::NOTEBOOKS_SHEET, NotebookExport::notebookHeaders(), $this->notebooks->notebookRows());
                    $this->writeSheet($writer, $header, ExportWorkbook::NOTEBOOK_ENTRIES_SHEET, NotebookExport::entryHeaders(), $this->notebooks->entryRows());
                    $this->writeHistorySheets($writer, $header);
                }
            }

            $writer->close();
            $complete = true;
        } finally {
            if (! $complete) {
                File::delete($path);
            }
        }

        return ['path' => $path, 'name' => $name];
    }

    private function writeInfoSheet(
        Writer $writer,
        Style $header,
        ExportScope $scope,
        string $name,
        string $today,
        bool $includeUnfinished,
        bool $includeArchived,
    ): void {
        $writer->getCurrentSheet()->setName(ExportWorkbook::INFO_SHEET);
        $writer->addRow(ExportWorkbook::row(['Field', 'Value'], [0 => $header, 1 => $header]));

        $counts = $scope->isCollection()
            ? [
                'Items' => $this->collection->itemCount(
                    $scope->collectionTab()?->feedbackType()
                        ?? throw new LogicException('A collection export must name its collection.'),
                    includeUnfinished: $includeUnfinished,
                    includeArchived: $includeArchived,
                ),
            ]
            : [
                'Sessions' => $this->sessions->sessionCount(),
                'Questions' => $this->sessions->questionCount(),
            ];

        if ($scope->includesNotebookSheets()) {
            $counts = [
                ...$counts,
                'Notebooks' => $this->notebooks->notebookCount(),
                'Notebook entries' => $this->notebooks->entryCount(),
                'Review sittings' => $this->reviews->sittingCount(),
                'Ratings' => $this->reviews->ratingCount(),
                'Custom reviews' => $this->reviews->customReviewCount(),
                'Custom review items' => $this->reviews->customReviewItemCount(),
                'Custom review attempts' => $this->reviews->attemptCount(),
                'Attempt snapshots' => $this->reviews->attemptItemCount(),
            ];
        }

        foreach (ExportWorkbook::infoRows(
            $scope,
            $name,
            $today,
            $counts,
            includeUnfinished: $includeUnfinished,
            includeArchived: $includeArchived,
        ) as $row) {
            $writer->addRow(ExportWorkbook::row($row));
        }
    }

    /**
     * The practice history, in the three grains the learner lived it: what they
     * rated, what they saved, and what they actually met in an attempt.
     */
    private function writeHistorySheets(Writer $writer, Style $header): void
    {
        $this->writeSheet($writer, $header, ExportWorkbook::REVIEW_HISTORY_SHEET, ReviewExport::historyHeaders(), $this->reviews->historyRows());
        $this->writeSheet($writer, $header, ExportWorkbook::CUSTOM_REVIEWS_SHEET, ReviewExport::customReviewHeaders(), $this->reviews->customReviewRows());
        $this->writeSheet($writer, $header, ExportWorkbook::CUSTOM_REVIEW_ITEMS_SHEET, ReviewExport::customReviewItemHeaders(), $this->reviews->customReviewItemRows());
        $this->writeSheet($writer, $header, ExportWorkbook::CUSTOM_ATTEMPTS_SHEET, ReviewExport::attemptHeaders(), $this->reviews->attemptRows());
    }

    /**
     * One data sheet: its title, its header row, and the rows as they are read.
     *
     * @param  list<string>  $headers
     * @param  Generator<int, array<int, mixed>>  $rows
     */
    private function writeSheet(Writer $writer, Style $header, string $name, array $headers, Generator $rows, ?int $dateColumn = null): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($name);
        $sheet->setSheetView(new SheetView(freezeRow: 2));

        $writer->addRow(ExportWorkbook::row($headers, array_fill(0, count($headers), $header)));

        // The day the practice happened stays a real date, so the learner can
        // sort and filter the file the way they would any other spreadsheet.
        $styles = $dateColumn === null
            ? []
            : [$dateColumn => new Style(format: 'yyyy-mm-dd')];

        foreach ($rows as $row) {
            $writer->addRow(ExportWorkbook::row($row, $styles));
        }
    }

    private function temporaryPath(): string
    {
        $directory = storage_path('framework/tmp/exports');
        File::ensureDirectoryExists($directory);

        // Two exports asked for one after another are separate files, so a
        // slower run can never overwrite a faster one underneath its own download.
        return $directory.'/'.bin2hex(random_bytes(8)).'.xlsx';
    }
}
