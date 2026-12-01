<?php

declare(strict_types=1);

namespace App\Actions\Exports;

use App\Queries\SessionExportRows;
use App\Support\LearnerDay;
use App\Support\SessionExport;
use Generator;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Writes the learner's sessions into a real workbook and hands back the file.
 *
 * The workbook is finished in a private temporary copy before anything is sent,
 * because a half-written spreadsheet would look like a backup the learner
 * cannot open. A run that fails partway deletes its own file, so nothing
 * incomplete is ever offered and nothing is left on the server: unlike a
 * database backup, an export is produced on request and not kept.
 */
final readonly class BuildSessionExportFile
{
    public function __construct(
        private SessionExportRows $rows,
        private LearnerDay $day,
    ) {}

    /**
     * @return array{path: string, name: string}
     */
    public function handle(): array
    {
        $today = $this->day->now()->format('Y-m-d');
        $name = 'spoken-english-sessions-'.$today.'.xlsx';
        $path = $this->temporaryPath();
        $header = new Style(fontBold: true);

        $writer = new Writer;
        $complete = false;

        try {
            $writer->openToFile($path);

            $this->writeInfoSheet($writer, $header, $name, $today);
            $this->writeSheet($writer, $header, SessionExport::SESSIONS_SHEET, SessionExport::sessionHeaders(), $this->rows->sessionRows());
            $this->writeSheet($writer, $header, SessionExport::FEEDBACK_SHEET, SessionExport::feedbackHeaders(), $this->rows->feedbackRows());

            $writer->close();
            $complete = true;
        } finally {
            if (! $complete) {
                File::delete($path);
            }
        }

        return ['path' => $path, 'name' => $name];
    }

    private function writeInfoSheet(Writer $writer, Style $header, string $name, string $today): void
    {
        $writer->getCurrentSheet()->setName(SessionExport::INFO_SHEET);
        $writer->addRow(Row::fromValuesWithStyle(['Field', 'Value'], $header));

        $rows = SessionExport::infoRows(
            $name,
            $today,
            $this->rows->sessionCount(),
            $this->rows->questionCount(),
        );

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
    }

    /**
     * One data sheet: its title, its header row, and the rows as they are read.
     *
     * @param  list<string>  $headers
     * @param  Generator<int, array<int, mixed>>  $rows
     */
    private function writeSheet(Writer $writer, Style $header, string $name, array $headers, Generator $rows): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($name);
        $sheet->setSheetView(new SheetView(freezeRow: 2));

        $writer->addRow(Row::fromValuesWithStyle($headers, $header));

        // The day the practice happened stays a real date, so the learner can
        // sort and filter the file the way they would any other spreadsheet.
        $date = new Style(format: 'yyyy-mm-dd');

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValuesWithStyles($row, [0 => $date]));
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
