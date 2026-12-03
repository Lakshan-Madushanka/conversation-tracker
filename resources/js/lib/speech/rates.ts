/**
 * The reading speeds the learner can choose.
 *
 * The same three values the Settings screen and the compact popup offer. A rate
 * is passed straight to the playback contract, so it stays a number here and a
 * label is only ever added for display.
 */

export const SPEECH_RATES = [0.75, 1, 1.25] as const;

export type SpeechRate = (typeof SPEECH_RATES)[number];

/** Whether a value is one of the speeds the app offers. */
export function isSpeechRate(value: unknown): value is SpeechRate {
    return (
        typeof value === 'number' &&
        (SPEECH_RATES as readonly number[]).includes(value)
    );
}

/** A stored or shared value that is no longer offered falls back to normal. */
export function normalizeSpeechRate(value: unknown): SpeechRate {
    return isSpeechRate(value) ? value : 1;
}

/** How a speed is written beside the control, such as `1.25×`. */
export function speechRateLabel(rate: number): string {
    return `${rate}×`;
}
