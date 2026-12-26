import { escapeHtml } from '@/lib/rich-text';

/** A bold key longer than this is skipped by Review. */
export const GRAMMAR_NOTE_MAX_KEY_WORDS = 4;

/** How many examples one note keeps at most. */
export const GRAMMAR_NOTE_MAX_EXAMPLES = 5;

/** Longest single example sentence imported from an AI template. */
export const GRAMMAR_NOTE_MAX_EXAMPLE_LENGTH = 300;

/**
 * Builds the safe HTML of an AI-template grammar note.
 *
 * Mirrors `App\Support\GrammarNoteHtml`: the key is wrapped in <strong> so the
 * note can make a Review blank, and the examples follow as a list. Template
 * validation checks the key first, so a note that reaches here is valid.
 */
export function buildGrammarNoteHtml(
    text: string,
    key: string,
    examples: readonly string[],
): string {
    const cleanText = collapse(text);
    const range = grammarKeyRange(cleanText, collapse(key));
    const paragraph =
        range === null
            ? `<p>${escapeHtml(cleanText)}</p>`
            : `<p>${escapeHtml(cleanText.slice(0, range.start))}<strong>${escapeHtml(cleanText.slice(range.start, range.end))}</strong>${escapeHtml(cleanText.slice(range.end))}</p>`;

    return paragraph + examplesHtml(examples);
}

/** Whether the key can be the note's bold part under Review's rule. */
export function isValidGrammarKey(text: string, key: string): boolean {
    return grammarKeyRange(collapse(text), collapse(key)) !== null;
}

function grammarKeyRange(
    text: string,
    key: string,
): { start: number; end: number } | null {
    const words = countWords(key);

    if (words < 1 || words > GRAMMAR_NOTE_MAX_KEY_WORDS) {
        return null;
    }

    const escaped = key.replace(/[.*+?^${}()|[\]\\]/gu, '\\$&');
    const match = new RegExp(
        `(?<![\\p{L}\\p{N}])${escaped}(?![\\p{L}\\p{N}])`,
        'iu',
    ).exec(text);

    if (match === null || match.index === undefined) {
        return null;
    }

    const start = match.index;
    const end = start + match[0].length;

    if (text.slice(0, start).trim() === '' && text.slice(end).trim() === '') {
        return null;
    }

    return { start, end };
}

function countWords(value: string): number {
    const text = value
        .trim()
        .replace(/^[\p{P}\p{S}\s]+|[\p{P}\p{S}\s]+$/gu, '');

    return text === '' ? 0 : text.split(/\s+/u).length;
}

function examplesHtml(examples: readonly string[]): string {
    const clean: string[] = [];

    for (const example of examples) {
        const text = collapse(example);

        if (text === '' || clean.includes(text)) {
            continue;
        }

        clean.push(text);

        if (clean.length === GRAMMAR_NOTE_MAX_EXAMPLES) {
            break;
        }
    }

    if (clean.length === 0) {
        return '';
    }

    return `<p>Examples:</p><ul>${clean.map((example) => `<li>${escapeHtml(example)}</li>`).join('')}</ul>`;
}

function collapse(value: string): string {
    return value.trim().replace(/\s+/gu, ' ');
}
