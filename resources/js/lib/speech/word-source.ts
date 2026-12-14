/**
 * Deciding whether the word highlight is driven by the browser or by the
 * estimate.
 *
 * A browser that advertises boundary events may still never send one for a
 * particular voice. Rather than wait forever, the reading gives the boundary a
 * short grace period; when nothing arrives, the estimate takes over and the
 * screen says so.
 */

/** What is driving the word highlight right now. */
export type WordHighlightSource = 'pending' | 'boundary' | 'estimate';

export interface WordSourceInput {
    /** Whether the provider claims to report word boundaries. */
    advertised: boolean;
    /** Whether at least one boundary has actually arrived. */
    observedBoundary: boolean;
    /** Milliseconds since the voice started speaking. */
    elapsedMs: number;
    /** How long to wait for the first boundary before estimating. */
    graceMs: number;
}

/**
 * Choose the source for the next highlighted word.
 *
 * A provider that never promised boundaries is estimated from the start. A
 * provider that promised them is trusted until the grace period runs out.
 * Once a boundary has arrived, it keeps control.
 */
export function chooseWordSource({
    advertised,
    observedBoundary,
    elapsedMs,
    graceMs,
}: WordSourceInput): WordHighlightSource {
    if (!advertised) {
        return 'estimate';
    }

    if (observedBoundary) {
        return 'boundary';
    }

    return elapsedMs >= graceMs ? 'estimate' : 'pending';
}
