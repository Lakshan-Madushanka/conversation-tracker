<?php

declare(strict_types=1);

use App\Actions\Exports\BuildSessionExportFile;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Support\SessionExport;
use Database\Seeders\ExportShowcaseSeeder;
use Illuminate\Support\Facades\File;
use OpenSpout\Reader\XLSX\Reader;

afterEach(function (): void {
    foreach (glob(storage_path('framework/tmp/exports/*.xlsx')) ?: [] as $file) {
        unlink($file);
    }
});

/**
 * The workbook the shipped writer produces from what is saved right now, read
 * back the way a learner opens the file they downloaded.
 *
 * @return array<string, list<array<int, mixed>>>
 */
function readSeededWorkbook(): array
{
    $file = app(BuildSessionExportFile::class)->handle();
    $reader = new Reader;
    $reader->open($file['path']);

    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];

        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }

        $sheets[$sheet->getName()] = $rows;
    }

    $reader->close();
    File::delete($file['path']);

    return $sheets;
}

it('seeds the words an export has to carry on past one cell', function (): void {
    // The seeder keeps itself out of every environment but the local one.
    app()['env'] = 'local';
    $this->seed(ExportShowcaseSeeder::class);

    $answer = PracticeQuestion::query()->value('answer_text');

    expect(mb_strlen($answer))->toBeGreaterThan(SessionExport::MAX_CELL_CHARS);

    $sheets = readSeededWorkbook();

    // The whole answer arrives as a block of rows, and the natural version
    // under it does the same thing on the other sheet.
    expect($sheets['Sessions'])->toHaveCount(4)
        ->and($sheets['Sessions'][1][8])->toBe('')
        ->and($sheets['Sessions'][3][8])->toBe('3 of 3')
        ->and(implode('', array_map(
            fn (array $row): string => (string) $row[6],
            array_slice($sheets['Sessions'], 1),
        )))->toBe($answer)
        ->and($sheets['Feedback'][3][3])->toBe('Natural version')
        ->and($sheets['Feedback'][3][8])->toBe('2 of 2');
});

it('seeds the showcase session only once', function (): void {
    app()['env'] = 'local';
    $this->seed(ExportShowcaseSeeder::class);
    $this->seed(ExportShowcaseSeeder::class);

    expect(PracticeSession::query()->count())->toBe(1)
        ->and(PracticeQuestion::query()->count())->toBe(1);
});

it('leaves the database alone outside a local install', function (): void {
    app()['env'] = 'production';

    // --force answers the command's own production warning, so the seeder
    // really runs and still decides to write nothing.
    $this->artisan('db:seed', [
        '--class' => ExportShowcaseSeeder::class,
        '--force' => true,
    ])->assertExitCode(0);

    expect(PracticeSession::query()->count())->toBe(0)
        ->and(PracticeQuestion::query()->count())->toBe(0);
});
