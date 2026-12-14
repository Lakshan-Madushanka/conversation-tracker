/**
 * An estimated word-by-word timing plan for a spoken sentence.
 *
 * Browsers do not all report where a voice has reached, and `speechSynthesis`
 * exposes no audio stream to measure. When boundary events are missing, the
 * avatar and the word highlight fall back to this estimate: a steady reading
 * speed, a short gap between words and a longer pause at punctuation. It is
 * deliberately approximate and is only used where the browser cannot say.
 */

import { wordRanges } from './segments';

/** One word and when the estimate expects it to be spoken. */
export interface WordTiming {
    /** Milliseconds from the start of the reading. */
    start: number;
    /** Milliseconds from the start of the reading. */
    end: number;
    /** Character offsets into the sentence the timing was built for. */
    charStart: number;
    charEnd: number;
}

/** A comfortable English reading speed for synthesized speech at rate 1. */
export const BASE_CHARS_PER_SECOND = 14.5;

/** Words are never flashed by faster than this. */
const MIN_WORD_DURATION_MS = 90;

/** A small breath between words, so the mouth does not run words together. */
const INTER_WORD_GAP_MS = 25;

/** How long a punctuation mark holds the next word back. */
const PUNCTUATION_PAUSE_MS: Record<string, number> = {
    ',': 140,
    ';': 180,
    ':': 180,
    '.': 300,
    '!': 300,
    '?': 300,
    '…': 300,
    '—': 200,
    '–': 160,
};

function clampRate(rate: number): number {
    return Number.isFinite(rate) && rate > 0 ? rate : 1;
}

/** The pause the punctuation after a word asks for, if any. */
function pauseAfter(text: string, end: number): number {
    let index = end;

    while (index < text.length && /\s/u.test(text[index] ?? '')) {
        index += 1;
    }

    const character = text[index];

    return character === undefined ? 0 : (PUNCTUATION_PAUSE_MS[character] ?? 0);
}

/**
 * Build the estimated plan for `text` at the given speech rate.
 *
 * The result is ordered, monotonic and shares its character offsets with the
 * sentence, so a boundary can be matched to the same word the estimate names.
 */
export function estimateWordSchedule(text: string, rate = 1): WordTiming[] {
    const words = wordRanges(text);
    const charactersPerSecond = BASE_CHARS_PER_SECOND * clampRate(rate);
    const schedule: WordTiming[] = [];

    let cursor = 0;

    for (const word of words) {
        const duration = Math.max(
            MIN_WORD_DURATION_MS,
            ((word.end - word.start) / charactersPerSecond) * 1000,
        );
        const start = cursor;
        const end = start + duration;

        schedule.push({
            start,
            end,
            charStart: word.start,
            charEnd: word.end,
        });

        cursor = end + Math.max(INTER_WORD_GAP_MS, pauseAfter(text, word.end));
    }

    return schedule;
}

/**
 * The word the estimate says is being spoken at `elapsedMs`.
 *
 * Before the first word there is nothing to show; after the last word the last
 * word stays current until the voice reports it has finished.
 */
export function wordIndexAt(
    schedule: readonly WordTiming[],
    elapsedMs: number,
): number | null {
    if (schedule.length === 0 || elapsedMs < (schedule[0]?.start ?? 0)) {
        return null;
    }

    let current = 0;

    for (let index = 0; index < schedule.length; index += 1) {
        if ((schedule[index]?.start ?? 0) <= elapsedMs) {
            current = index;
        } else {
            break;
        }
    }

    return current;
}

/** When the estimate expects the reading to finish, in milliseconds. */
export function estimatedDuration(schedule: readonly WordTiming[]): number {
    return schedule.at(-1)?.end ?? 0;
}
