/**
 * Turning spoken text into the written words it contains.
 *
 * The browser reports where in the spoken string it has reached. Those
 * offsets have to point back at the words the learner can see, so every word
 * is measured once and looked up by offset. Contractions, numbers and
 * hyphenated words stay whole rather than being picked apart.
 */

/** One written word, as character offsets into the projected text. */
export interface WordRange {
    start: number;
    end: number;
}

/** The fallback pattern used where the platform has no word segmenter. */
const FALLBACK_WORD = /[\p{L}\p{N}]+(?:[-.,:'’][\p{L}\p{N}]+)*/gu;

/** Every spoken word in `text`, shifted by `offset` into a larger string. */
export function wordRanges(text: string, offset = 0): WordRange[] {
    const ranges: WordRange[] = [];

    if (typeof Intl !== 'undefined' && 'Segmenter' in Intl) {
        const segmenter = new Intl.Segmenter(undefined, {
            granularity: 'word',
        });

        for (const part of segmenter.segment(text)) {
            if (!part.isWordLike) {
                continue;
            }

            ranges.push({
                start: offset + part.index,
                end: offset + part.index + part.segment.length,
            });
        }

        return ranges;
    }

    for (const match of text.matchAll(FALLBACK_WORD)) {
        const start = match.index ?? 0;

        ranges.push({
            start: offset + start,
            end: offset + start + match[0].length,
        });
    }

    return ranges;
}

/**
 * The word the voice has reached.
 *
 * A boundary may land on the space just before a word, so the next word wins.
 * When the voice has run past the last word there is nothing to highlight, and
 * the caller keeps whatever it had.
 */
export function wordAtOffset(
    ranges: WordRange[],
    offset: number,
): WordRange | null {
    let next: WordRange | null = null;

    for (const range of ranges) {
        if (offset < range.start) {
            next ??= range;
            continue;
        }

        if (offset < range.end) {
            return range;
        }
    }

    return next;
}
