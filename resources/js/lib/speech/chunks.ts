/**
 * Cutting a passage into parts the voice can speak one after another.
 *
 * A long answer should not make the learner wait for the whole thing before
 * they can stop. Each part still ends at a natural pause where possible, and
 * carries its offset into the whole projected text so the highlight keeps its
 * place from one part to the next.
 */

/** One part of a passage, ready to hand to the provider. */
export interface SpeechChunk {
    /** The words to speak. Whitespace at either end has been dropped. */
    text: string;
    /** Where the first spoken character sits in the whole projected text. */
    start: number;
}

/** Roughly a comfortable sentence or two; short enough to stop quickly. */
const MAX_CHUNK = 180;

/** A sentence end, followed by whitespace or the end of the window. */
const SENTENCE_END = /[.!?;]/gu;

/** A softer place to pause when no sentence ends inside the window. */
const CLAUSE_END = /[,:]/gu;

/**
 * Split `text` into speakable parts of at most `maxChars` characters.
 *
 * Breaks prefer a sentence end, then a comma or colon, then any space. A
 * single word longer than the limit is still spoken, rather than being cut in
 * half.
 */
export function speechChunks(
    text: string,
    maxChars = MAX_CHUNK,
): SpeechChunk[] {
    const chunks: SpeechChunk[] = [];
    let start = 0;

    while (start < text.length) {
        let end = Math.min(start + maxChars, text.length);

        if (end < text.length) {
            const window = text.slice(start, end);
            const pause = bestBreak(window);

            if (pause > 0) {
                end = start + pause;
            } else {
                // No pause inside the window: run on to the next space so a
                // word is never cut in half, but do not run away forever.
                const space = text.indexOf(' ', end);

                if (space !== -1 && space - start <= maxChars * 2) {
                    end = space;
                }
            }
        }

        const raw = text.slice(start, end);
        const leading = raw.length - raw.trimStart().length;
        const spoken = raw.trim();

        if (spoken.length > 0) {
            chunks.push({ text: spoken, start: start + leading });
        }

        start = end;
    }

    return chunks;
}

/** The offset after the best pause inside `window`, or 0 when there is none. */
function bestBreak(window: string): number {
    const match = lastMatch(window, SENTENCE_END);

    if (match > 0) {
        return match;
    }

    const clause = lastMatch(window, CLAUSE_END);

    if (clause > 0) {
        return clause;
    }

    return window.lastIndexOf(' ');
}

/** The index just after the last match, or 0 when the pattern is absent. */
function lastMatch(window: string, pattern: RegExp): number {
    let last = 0;

    for (const match of window.matchAll(pattern)) {
        last = (match.index ?? 0) + match[0].length;
    }

    return last;
}
