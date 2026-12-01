<?php

declare(strict_types=1);

use App\Actions\Exports\BuildExportFile;
use App\Enums\ExportScope;
use App\Models\CollectionItemMark;
use App\Models\Notebook;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Support\ExportWorkbook;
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
function readSeededWorkbook(ExportScope $scope = ExportScope::SessionsOnly): array
{
    $file = app(BuildExportFile::class)->handle($scope);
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

    expect(mb_strlen($answer))->toBeGreaterThan(ExportWorkbook::MAX_CELL_CHARS);

    $sheets = readSeededWorkbook();
    $natural = array_values(array_filter(
        array_slice($sheets['Feedback'], 1),
        fn (array $row): bool => (string) $row[3] === 'Natural version',
    ));

    // The whole answer arrives as a block of rows, and the natural version
    // under it does the same thing on the other sheet.
    expect($sheets['Sessions'])->toHaveCount(4)
        ->and($sheets['Sessions'][1][8])->toBe('')
        ->and($sheets['Sessions'][3][8])->toBe('3 of 3')
        ->and(implode('', array_map(
            fn (array $row): string => (string) $row[6],
            array_slice($sheets['Sessions'], 1),
        )))->toBe($answer)
        ->and($natural)->toHaveCount(2)
        ->and($natural[1][16])->toBe('2 of 2');
});

it('seeds the same spelling kept in three places and marked in only one', function (): void {
    app()['env'] = 'local';
    $this->seed(ExportShowcaseSeeder::class);

    $sheets = readSeededWorkbook(ExportScope::AllData);
    $description = (string) Notebook::query()->where('name', 'Export showcase rivers')->value('description_text');
    $parts = (int) ceil(mb_strlen($description) / ExportWorkbook::MAX_CELL_CHARS);

    // One board's rows of the word, and the other board's, and the session's.
    $boards = array_values(array_filter(
        array_slice($sheets['Notebook entries'], 1),
        fn (array $row): bool => (string) $row[3] === 'bank',
    ));
    $session = array_values(array_filter(
        array_slice($sheets['Feedback'], 1),
        fn (array $row): bool => (string) $row[4] === 'bank',
    ));
    $rivers = array_values(array_filter(
        array_slice($sheets['Notebooks'], 1),
        fn (array $row): bool => (string) $row[0] === 'Export showcase rivers',
    ));

    expect($boards)->toHaveCount(3)
        // The two rows one board holds of one word are the one item they are.
        ->and($boards[1][6])->toBe($boards[2][6])
        // Another board's same spelling is another item, and borrows nothing.
        ->and($boards[0][6])->not->toBe($boards[1][6])
        ->and($session[0][8])->toBe('bank')
        ->and($boards[0][0])->toBe('Export showcase paths')
        ->and(array_slice($boards[0], 7, 3))->toBe(['', '', ''])
        ->and($boards[1][7])->toBe('Yes')
        ->and($boards[1][8])->toBe('Still difficult')
        ->and($boards[1][9])->toBe('Mind the river meaning; the money one is a different day.')
        ->and($boards[1][10])->not->toBe('')
        ->and((int) $boards[1][12])->toBe(2)
        ->and($boards[1][13])->toBe('Learned')
        // The description no cell can hold arrives whole, over the rows below it.
        ->and($rivers)->toHaveCount($parts)
        ->and(implode('', array_map(
            fn (array $row): string => (string) $row[2],
            $rivers,
        )))->toBe($description)
        ->and($rivers[1][6])->toBe('2 of '.$parts)
        // The board's own topic is named on every continuing row, so a sorted
        // sheet still says whose words each row is.
        ->and($rivers[1][1])->toBe($rivers[0][1]);
});

it('seeds the practice history the review sheets are built from', function (): void {
    app()['env'] = 'local';
    $this->seed(ExportShowcaseSeeder::class);

    $sheets = readSeededWorkbook(ExportScope::AllData);
    $sittings = array_map(fn (array $row): string => (string) $row[1], $sheets['Review history']);
    $attempts = array_map(
        fn (array $row): array => [(string) $row[6], (string) $row[9], (string) $row[10], (string) $row[13]],
        $sheets['Custom attempts'],
    );

    expect($sittings)->toContain('Daily review')
        ->and($sittings)->toContain('Quick review')
        ->and($sheets['Custom reviews'])->toHaveCount(4)
        ->and(array_map(fn (array $row): string => (string) $row[2], array_slice($sheets['Custom reviews'], 1)))
        ->toBe(['Empty', 'Draft', 'Finished'])
        // The mistake snapshot carries the correction the attempt showed it,
        // read out of the card rather than from the row that still exists.
        ->and($attempts)->toContain(['Mistake', 'We did walked the harbour road.', 'We walked the harbour road.', ''])
        // The word whose board was deleted keeps its own snapshot and its marker.
        ->and($attempts)->toContain(['Vocabulary', 'towpath', 'the path beside a canal', 'Deleted']);
});

it('seeds the showcase rows only once', function (): void {
    app()['env'] = 'local';
    $this->seed(ExportShowcaseSeeder::class);
    $this->seed(ExportShowcaseSeeder::class);

    expect(PracticeSession::query()->count())->toBe(1)
        ->and(PracticeQuestion::query()->count())->toBe(1)
        ->and(Notebook::query()->count())->toBe(2)
        ->and(CollectionItemMark::query()->count())->toBe(1);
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
        ->and(PracticeQuestion::query()->count())->toBe(0)
        ->and(Notebook::query()->count())->toBe(0);
});
