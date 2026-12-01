<?php

declare(strict_types=1);

use App\Enums\ExportScope;
use App\Support\ExportWorkbook;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Style\Style;

/**
 * The shaping rules that every sheet in every export reads, checked without a
 * database or a file.
 */
it('writes learner text as literal text even when it starts like a formula', function (): void {
    $row = ExportWorkbook::row(['=HYPERLINK("http://example.test")', 'plain', 5, '', null]);

    expect($row->cells[0])->toBeInstanceOf(StringCell::class)
        ->and($row->cells[0]->getValue())->toBe('=HYPERLINK("http://example.test")')
        ->and($row->cells[1])->toBeInstanceOf(StringCell::class)
        ->and($row->cells[2])->toBeInstanceOf(NumericCell::class)
        ->and($row->cells[3])->toBeInstanceOf(EmptyCell::class)
        ->and($row->cells[4])->toBeInstanceOf(EmptyCell::class);
});

it('keeps each column style on the cell that asked for it', function (): void {
    $bold = new Style(fontBold: true);
    $date = new Style(format: 'yyyy-mm-dd');

    $row = ExportWorkbook::row(['date', 'header'], [0 => $date, 1 => $bold]);

    expect($row->cells[0]->style)->toBe($date)
        ->and($row->cells[1]->style)->toBe($bold);
});

it('repeats the naming columns on every continuation row', function (): void {
    $long = str_repeat('x', ExportWorkbook::MAX_CELL_CHARS + 1);

    $rows = ExportWorkbook::continuingRows(['Session', 'Travel'], [$long, 'short']);

    expect($rows)->toHaveCount(2)
        ->and($rows[0][0])->toBe('Session')
        ->and($rows[1][0])->toBe('Session')
        ->and($rows[1][1])->toBe('Travel')
        ->and($rows[1][2])->toBe('x')
        ->and($rows[1][3])->toBe('')
        ->and($rows[0][4])->toBe('')
        ->and($rows[1][4])->toBe('2 of 2');
});

it('names one session-state combination the same way the screen and the file do', function (): void {
    expect(ExportScope::stateKey(false, false))->toBe('none')
        ->and(ExportScope::stateKey(true, false))->toBe('unfinished')
        ->and(ExportScope::stateKey(false, true))->toBe('archived')
        ->and(ExportScope::stateKey(true, true))->toBe('both');
});

it('names a collection file for the session states the learner chose', function (): void {
    expect(ExportScope::Vocabulary->fileName('2026-12-01'))
        ->toBe('spoken-english-vocabulary-2026-12-01.xlsx')
        ->and(ExportScope::Vocabulary->fileName('2026-12-01', includeUnfinished: true))
        ->toBe('spoken-english-vocabulary-with-unfinished-2026-12-01.xlsx')
        ->and(ExportScope::Vocabulary->fileName('2026-12-01', includeArchived: true))
        ->toBe('spoken-english-vocabulary-with-archived-2026-12-01.xlsx')
        ->and(ExportScope::Vocabulary->fileName('2026-12-01', includeUnfinished: true, includeArchived: true))
        ->toBe('spoken-english-vocabulary-with-unfinished-and-archived-2026-12-01.xlsx')
        // A wider scope already carries every session, so options never change
        // its name.
        ->and(ExportScope::AllData->fileName('2026-12-01', includeUnfinished: true, includeArchived: true))
        ->toBe('spoken-english-all-data-2026-12-01.xlsx');
});

it('offers every session-state copy for a collection and one copy for a wider scope', function (): void {
    expect(ExportScope::Vocabulary->coverageByState())
        ->toHaveKeys(['none', 'unfinished', 'archived', 'both'])
        ->and(ExportScope::AllData->coverageByState())
        ->toHaveKeys(['none']);
});

it('composes a collection coverage from its base and the states the learner turned on', function (): void {
    $base = ExportScope::Vocabulary->coverage();
    $unfinished = ExportScope::Vocabulary->coverage(includeUnfinished: true);
    $archived = ExportScope::Vocabulary->coverage(includeArchived: true);
    $both = ExportScope::Vocabulary->coverage(includeUnfinished: true, includeArchived: true);

    expect($base['included'])->toHaveCount(2)
        ->and($unfinished['included'])->toHaveCount(3)
        ->and($archived['included'])->toHaveCount(3)
        ->and($both['included'])->toHaveCount(4)
        // The default copy names both missing states and how to keep them.
        ->and($base['omitted'])->toContain(
            'Items from unfinished and archived sessions. Turn on either session option above to keep them.',
        )
        // Turning one state on leaves only the other one named as missing.
        ->and($unfinished['omitted'])->toContain('Items from archived sessions.')
        ->and($unfinished['omitted'])->not->toContain('Items from unfinished sessions.')
        ->and($archived['omitted'])->toContain('Items from unfinished sessions.')
        ->and($archived['omitted'])->not->toContain('Items from archived sessions.')
        ->and($both['omitted'])
        ->toBe([
            'The other three collections.',
            'Sessions, notebooks, review history and custom reviews.',
        ]);
});

it('leaves the wider scopes untouched by the collection session options', function (): void {
    expect(ExportScope::AllData->coverage(includeUnfinished: true, includeArchived: true))
        ->toBe(ExportScope::AllData->coverage())
        ->and(ExportScope::SessionsOnly->coverage(includeUnfinished: true, includeArchived: true))
        ->toBe(ExportScope::SessionsOnly->coverage());
});
