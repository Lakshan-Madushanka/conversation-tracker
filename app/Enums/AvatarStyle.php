<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The talking avatar a learner sees during an AI conversation.
 *
 * Both models ship with the app and carry the same blendshapes, so the choice
 * is presentation only. An admin sets the installation default and a learner
 * can keep their own pick; a stored value that is no longer offered falls back
 * to the app default rather than blocking the conversation.
 */
enum AvatarStyle: string
{
    case Anime = 'anime';

    case Human = 'human';

    public function label(): string
    {
        return match ($this) {
            self::Anime => 'Anime',
            self::Human => 'Human',
        };
    }

    public static function default(): self
    {
        return self::Human;
    }

    /** A stored value that is no longer offered falls back to the default. */
    public static function fromStored(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::default();
    }
}
