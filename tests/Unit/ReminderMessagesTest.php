<?php

declare(strict_types=1);

use App\Support\ReminderMessages;

it('picks the next built-in message and wraps around the library', function (): void {
    $first = ReminderMessages::next(null);
    $second = ReminderMessages::next($first['key']);

    expect($first['text'])->not->toBe('')
        ->and($second['key'])->not->toBe($first['key'])
        ->and($second['text'])->not->toBe($first['text']);

    $current = $first['key'];
    $steps = 0;

    do {
        $current = ReminderMessages::next($current)['key'];
        $steps += 1;
    } while ($current !== $first['key'] && $steps < 25);

    expect($current)->toBe($first['key'])
        ->and($steps)->toBeGreaterThan(1);
});

it('resolves a stored message key and ignores an unknown one', function (): void {
    $first = ReminderMessages::next(null);

    expect(ReminderMessages::text($first['key']))->toBe($first['text'])
        ->and(ReminderMessages::text('missing'))->toBeNull()
        ->and(ReminderMessages::text(null))->toBeNull();
});
