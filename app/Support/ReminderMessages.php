<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The built-in library of short, encouraging messages for missed-day follow-ups.
 *
 * Every entry is original, gentle and free of scores, guilt or references to
 * the learner's study content, so it is safe to show on a shared device. One
 * selection boundary keeps the wording editable without touching scheduling or
 * delivery, and rotation picks the next entry after the last one delivered.
 */
final class ReminderMessages
{
    /** @var array<string, string> */
    private const array MESSAGES = [
        'every-step-counts' => 'Every small step forward counts.',
        'begin-again' => 'Beginning again is part of learning.',
        'kind-to-tomorrow' => 'A few minutes today is a kindness to tomorrow\'s you.',
        'one-gentle-practice' => 'Progress is built one gentle practice at a time.',
        'just-present' => 'You don\'t have to be perfect — just present.',
        'words-find-a-home' => 'Mistakes are how new words find a home.',
        'come-as-you-are' => 'Come as you are; practice will meet you there.',
        'brighten-the-day' => 'One short review can brighten the whole day.',
        'thank-yourself' => 'Your future self will thank you for a few minutes now.',
        'small-kind-steps' => 'Learning a language is a marathon of small, kind steps.',
    ];

    private function __construct() {}

    /**
     * The next message after the one last delivered, wrapping around the list.
     *
     * @return array{key: string, text: string}
     */
    public static function next(?string $lastKey): array
    {
        $keys = array_keys(self::MESSAGES);
        $position = $lastKey === null ? false : array_search($lastKey, $keys, true);
        $index = $position === false ? 0 : ($position + 1) % count($keys);
        $key = $keys[$index];

        return ['key' => $key, 'text' => self::MESSAGES[$key]];
    }

    /** The message text for a stored key, or null when the key is unknown. */
    public static function text(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }

        return self::MESSAGES[$key] ?? null;
    }
}
