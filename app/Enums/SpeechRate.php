<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The playback speeds the learner can choose for read-aloud.
 *
 * A normal reading is the default. The value is passed straight to the speech
 * provider, which is why it is stored as the decimal string the contract
 * accepts rather than as a human-facing label.
 */
enum SpeechRate: string
{
    case Slow = '0.75';

    case Normal = '1';

    case Fast = '1.25';

    public function rate(): float
    {
        return (float) $this->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::Slow => '0.75× — slower',
            self::Normal => '1× — normal',
            self::Fast => '1.25× — faster',
        };
    }

    public static function default(): self
    {
        return self::Normal;
    }

    /** A stored value that is no longer offered falls back to normal speed. */
    public static function fromStored(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::default();
    }
}
