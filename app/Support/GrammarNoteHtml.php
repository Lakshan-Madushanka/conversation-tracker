<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Builds the safe HTML of an AI-written grammar note.
 *
 * The model returns a plain explanation, the 1 to 4 word key the learner should
 * recall, and a few example sentences. The key is wrapped in <strong> so the
 * note follows the same Review rule as a note the learner bolded by hand. A key
 * that cannot make a usable blank leaves the note plain and says so, so the
 * editor can point it out to the learner.
 */
final class GrammarNoteHtml
{
    /** A bold part longer than this is skipped by Review. */
    public const int MAX_KEY_WORDS = 4;

    /** How many examples one note keeps at most. */
    public const int MAX_EXAMPLES = 5;

    /**
     * @param  list<string>  $examples
     * @return array{html: string, needs_bold: bool}|null
     */
    public static function build(string $text, string $key, array $examples = []): ?array
    {
        $text = self::collapse($text);

        if ($text === '') {
            return null;
        }

        $examples = self::examples($examples);
        $range = self::keyRange($text, self::collapse($key));

        if ($range === null) {
            return [
                'html' => '<p>'.self::escape($text).'</p>'.self::examplesHtml($examples),
                'needs_bold' => true,
            ];
        }

        $bold = '<p>'
            .self::escape(substr($text, 0, $range['start']))
            .'<strong>'.self::escape(substr($text, $range['start'], $range['end'] - $range['start'])).'</strong>'
            .self::escape(substr($text, $range['end']))
            .'</p>';

        return [
            'html' => $bold.self::examplesHtml($examples),
            'needs_bold' => false,
        ];
    }

    /**
     * The byte range of the first whole-word key match, or null when the key
     * cannot be the note's bold part.
     *
     * @return array{start: int, end: int}|null
     */
    private static function keyRange(string $text, string $key): ?array
    {
        $words = self::countWords($key);

        if ($words < 1 || $words > self::MAX_KEY_WORDS) {
            return null;
        }

        $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($key, '/').'(?![\p{L}\p{N}])/iu';

        if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $start = $match[0][1];
        $end = $start + strlen($match[0][0]);

        if (trim(substr($text, 0, $start)) === '' && trim(substr($text, $end)) === '') {
            return null;
        }

        return ['start' => $start, 'end' => $end];
    }

    /** How many words a bold part holds, ignoring outer punctuation. */
    private static function countWords(string $text): int
    {
        $text = trim($text);
        $text = preg_replace('/^[\p{P}\p{S}\s]+|[\p{P}\p{S}\s]+$/u', '', $text) ?? '';

        return $text === '' ? 0 : count(preg_split('/\s+/u', $text) ?: []);
    }

    /**
     * @param  list<string>  $examples
     * @return list<string>
     */
    private static function examples(array $examples): array
    {
        $clean = [];

        foreach ($examples as $example) {
            $text = self::collapse($example);

            if ($text === '' || in_array($text, $clean, true)) {
                continue;
            }

            $clean[] = $text;

            if (count($clean) === self::MAX_EXAMPLES) {
                break;
            }
        }

        return $clean;
    }

    /**
     * @param  list<string>  $examples
     */
    private static function examplesHtml(array $examples): string
    {
        if ($examples === []) {
            return '';
        }

        $items = '';

        foreach ($examples as $example) {
            $items .= '<li>'.self::escape($example).'</li>';
        }

        return '<p>Examples:</p><ul>'.$items.'</ul>';
    }

    private static function collapse(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
