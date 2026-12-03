<?php

declare(strict_types=1);

use App\Enums\SpeechRate;

it('offers the three reading speeds and defaults to normal', function (): void {
    expect(SpeechRate::cases())->toHaveCount(3)
        ->and(SpeechRate::default())->toBe(SpeechRate::Normal)
        ->and(SpeechRate::Normal->rate())->toBe(1.0)
        ->and(SpeechRate::Slow->label())->toContain('slower')
        ->and(SpeechRate::Fast->label())->toContain('faster');
});

it('falls back to normal speed for a value it does not offer', function (): void {
    expect(SpeechRate::fromStored('0.75'))->toBe(SpeechRate::Slow)
        ->and(SpeechRate::fromStored('2'))->toBe(SpeechRate::Normal)
        ->and(SpeechRate::fromStored(null))->toBe(SpeechRate::Normal);
});
