<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use ZipArchive;

/**
 * Reads back the workbook a download handed over.
 *
 * The learner's proof of an export is the file they open, so every export test
 * goes through the route and then reads the rows the spreadsheet would show,
 * instead of asserting on the classes that built them.
 */
final class ExportFileReader
{
    /**
     * Every sheet of the downloaded file, by name, in the order it appears.
     *
     * @return array<string, list<list<mixed>>>
     */
    public static function sheets(TestResponse $response): array
    {
        $path = tempnam(sys_get_temp_dir(), 'export-').'.xlsx';
        file_put_contents($path, (string) file_get_contents($response->getFile()->getPathname()));

        $reader = new Reader;
        $reader->open($path);

        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];

            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }

            $sheets[$sheet->getName()] = $rows;
        }

        $reader->close();
        unlink($path);

        return $sheets;
    }

    /**
     * One sheet with its header row removed, so a test reads saved rows only.
     *
     * @return list<list<mixed>>
     */
    public static function rows(TestResponse $response, string $sheet): array
    {
        return array_slice(self::sheets($response)[$sheet] ?? [], 1);
    }

    /**
     * The header row of one sheet, which is where the columns of a new scope
     * are agreed with the learner reading the file.
     *
     * @return list<mixed>
     */
    public static function header(TestResponse $response, string $sheet): array
    {
        return self::sheets($response)[$sheet][0] ?? [];
    }

    /** @return list<string> */
    public static function sheetNames(TestResponse $response): array
    {
        return array_keys(self::sheets($response));
    }

    /**
     * The Export info sheet as field => value, which is where the file states
     * what it covers and what it leaves out.
     *
     * @return array<string, string>
     */
    public static function info(TestResponse $response): array
    {
        $info = [];

        foreach (self::rows($response, 'Export info') as $row) {
            $info[(string) $row[0]] = (string) $row[1];
        }

        return $info;
    }

    /**
     * How many live formula cells the workbook contains.
     *
     * A saved word that happens to start with "=" must stay literal text, so a
     * formula-safe export writes it as a string cell and leaves the sheet XML
     * without a single <f> element. Reading the archive directly is the only way
     * to tell a literal "=" from a formula the reader would otherwise evaluate.
     */
    public static function formulaCount(TestResponse $response): int
    {
        $archive = new ZipArchive;

        if ($archive->open($response->getFile()->getPathname()) !== true) {
            return 0;
        }

        $count = 0;

        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = $archive->getNameIndex($index);

            if ($name === false || preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name) !== 1) {
                continue;
            }

            $count += (int) preg_match_all('#<f(?:\s[^>]*)?>#', (string) $archive->getFromIndex($index));
        }

        $archive->close();

        return $count;
    }

    /**
     * The text of every sheet of the file, for the times a test has to be sure
     * a value appears nowhere rather than only in the wrong place.
     */
    public static function text(TestResponse $response): string
    {
        $flat = [];

        foreach (self::sheets($response) as $rows) {
            foreach ($rows as $row) {
                foreach ($row as $cell) {
                    $flat[] = is_scalar($cell) ? (string) $cell : '';
                }
            }
        }

        return implode("\n", $flat);
    }

    /** Removes the private temporary copies a run leaves behind. */
    public static function clearTempFiles(): void
    {
        foreach (glob(storage_path('framework/tmp/exports/*.xlsx')) ?: [] as $file) {
            unlink($file);
        }
    }

    /** Whether no temporary copy survived the run, which is the sign of a clean finish. */
    public static function tempFiles(): array
    {
        return glob(storage_path('framework/tmp/exports/*.xlsx')) ?: [];
    }
}
