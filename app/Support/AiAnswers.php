<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The careful read of an AI answer's text fields.
 *
 * The provider is asked for a shape and usually answers with it, but a model
 * that returns a number where a sentence belongs, or a runaway list, is a
 * shaping problem rather than a crash. These helpers keep only what the editor
 * can actually hold: short plain-text strings, in order, without duplicates.
 */
final class AiAnswers
{
    /** How long a single sentence-shaped answer may be before it is cut. */
    public const int MAX_TEXT_LENGTH = 500;

    /**
     * One clean plain-text sentence, or an empty string when the value is not
     * text at all.
     *
     * Whitespace is collapsed because the editor holds these as single blocks,
     * and a long answer is cut at a word rather than mid-syllable.
     */
    public static function text(mixed $value, int $maxLength = self::MAX_TEXT_LENGTH): string
    {
        if (! is_string($value)) {
            return '';
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $value));

        if ($text === '') {
            return '';
        }

        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        $cut = mb_substr($text, 0, $maxLength);
        $lastSpace = mb_strrpos($cut, ' ');

        return rtrim($lastSpace === false ? $cut : mb_substr($cut, 0, $lastSpace), ' ,;:.');
    }

    /**
     * The usable strings from a list the provider returned.
     *
     * @return list<string>
     */
    public static function texts(mixed $value, int $max, int $maxLength = self::MAX_TEXT_LENGTH): array
    {
        if (! is_array($value)) {
            return [];
        }

        $texts = [];

        foreach ($value as $item) {
            $text = self::text($item, $maxLength);

            if ($text === '' || in_array($text, $texts, true)) {
                continue;
            }

            $texts[] = $text;

            if (count($texts) === $max) {
                break;
            }
        }

        return $texts;
    }

    /**
     * The usable rows from a list of objects the provider returned.
     *
     * A row is kept when the fields that carry the teaching are present: an
     * entry with only a heading and no explanation is noise the learner would
     * have to delete by hand.
     *
     * @param  list<string>  $required  fields a row is worthless without
     * @param  array<string, int>  $maxLengths  field name => character bound
     * @return list<array<string, string>>
     */
    public static function rows(mixed $value, array $required, array $maxLengths, int $max): array
    {
        if (! is_array($value)) {
            return [];
        }

        $rows = [];

        foreach ($value as $item) {
            if (! is_array($item)) {
                continue;
            }

            $row = [];
            $usable = true;

            foreach ($maxLengths as $field => $maxLength) {
                $text = self::text($item[$field] ?? null, $maxLength);

                if ($text === '' && in_array($field, $required, true)) {
                    $usable = false;

                    break;
                }

                $row[$field] = $text;
            }

            if (! $usable || implode('', $row) === '') {
                continue;
            }

            $rows[] = $row;

            if (count($rows) === $max) {
                break;
            }
        }

        return $rows;
    }
}
