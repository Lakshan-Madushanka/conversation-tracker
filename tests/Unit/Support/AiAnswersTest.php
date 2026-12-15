<?php

declare(strict_types=1);

use App\Support\AiAnswers;

it('reads one sentence back as a single clean line', function (): void {
    expect(AiAnswers::text("  Ordering   coffee,\n with the barista  \n"))
        ->toBe('Ordering coffee, with the barista');
});

it('gives up on a value that is not text at all', function (): void {
    expect(AiAnswers::text(42))->toBe('')
        ->and(AiAnswers::text(null))->toBe('')
        ->and(AiAnswers::text(['a list']))->toBe('')
        ->and(AiAnswers::text('   '))->toBe('');
});

it('cuts a long sentence at a word rather than mid-syllable', function (): void {
    $text = str_repeat('word ', 200);

    $clean = AiAnswers::text($text, 60);

    expect(mb_strlen($clean))->toBeLessThanOrEqual(60)
        ->and(str_starts_with($text, $clean.' '))->toBeTrue()
        // The cut never leaves a dangling separator behind.
        ->and($clean)->not->toMatch('/[ ,;:.]$/');
});

it('keeps the usable strings from a provider list, in order and without repeats', function (): void {
    expect(AiAnswers::texts(['Ordering coffee', '', '  ', 'Ordering coffee', 'At the vet'], 5))
        ->toBe(['Ordering coffee', 'At the vet']);
});

it('bounds the list at the count the feature asked for', function (): void {
    expect(AiAnswers::texts(['one', 'two', 'three', 'four'], 2))->toBe(['one', 'two'])
        ->and(AiAnswers::texts('not a list', 3))->toBe([]);
});

it('holds every named field of a row, even when the provider skipped one', function (): void {
    $rows = AiAnswers::rows(
        [['original' => 'I go there yesterday', 'correction' => 'I went there yesterday']],
        required: ['original', 'correction'],
        maxLengths: ['original' => 300, 'correction' => 300, 'reason' => 300],
        max: 6,
    );

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toBe([
            'original' => 'I go there yesterday',
            'correction' => 'I went there yesterday',
            'reason' => '',
        ]);
});

it('drops a row that is missing the field carrying the teaching', function (): void {
    $rows = AiAnswers::rows(
        [
            ['original' => 'I go there yesterday', 'reason' => 'past tense'],
            ['original' => 'She like tea', 'correction' => 'She likes tea'],
            'not a row',
        ],
        required: ['original', 'correction'],
        maxLengths: ['original' => 300, 'correction' => 300, 'reason' => 300],
        max: 6,
    );

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['original'])->toBe('She like tea');
});

it('keeps rows to the bound and gives up when nothing is usable', function (): void {
    $many = array_fill(0, 10, ['word' => 'queue', 'meaning' => 'a line']);

    expect(AiAnswers::rows(
        $many,
        required: ['word', 'meaning'],
        maxLengths: ['word' => 80, 'meaning' => 300],
        max: 3,
    ))->toHaveCount(3)
        ->and(AiAnswers::rows([], required: ['word'], maxLengths: ['word' => 80], max: 3))->toBe([])
        ->and(AiAnswers::rows(null, required: ['word'], maxLengths: ['word' => 80], max: 3))->toBe([]);
});
