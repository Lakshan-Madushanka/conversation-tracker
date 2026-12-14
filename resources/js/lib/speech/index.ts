/**
 * The single place the app chooses how it speaks.
 *
 * Screens, the highlight and the playback composable import from here, not
 * from a browser API. Swapping in a recorded or hosted provider later means
 * writing another adapter and replacing the one line below; no screen, no
 * highlight rule and no no-autoplay rule changes.
 */

import { createBrowserSpeech } from './browser-speech';
import type { SpeechProvider } from './contract';

let provider: SpeechProvider | null = null;

/** The playback provider every screen shares. */
export function getSpeech(): SpeechProvider {
    provider ??= createBrowserSpeech();

    return provider;
}

/**
 * The one reading allowed to speak at a time, across the whole page.
 *
 * A new reading stops the previous one first, so a learner can never end up
 * hearing two things at once. The slot is shared with the recording controls,
 * which call `stopActiveSpeech()` before their own audio starts.
 */
let activeStop: (() => void) | null = null;

/** Claim the single speaking slot; the reading holding it stops first. */
export function beginActiveSpeech(stop: () => void): void {
    activeStop?.();
    activeStop = stop;
}

/** Whether this reading is the one holding the speaking slot. */
export function isActiveSpeech(stop: () => void): boolean {
    return activeStop === stop;
}

/** Release the slot when this reading finishes or stops. */
export function endActiveSpeech(stop: () => void): void {
    if (activeStop === stop) {
        activeStop = null;
    }
}

/** Stop the reading currently holding the slot, if any. */
export function stopActiveSpeech(): void {
    activeStop?.();
}

/**
 * Replace the provider, for a test double or a future speech source. Stops
 * whatever was speaking so a swap can never leave two voices running.
 */
export function setSpeech(next: SpeechProvider | null): void {
    provider?.stop();
    provider = next;
}

export type {
    SpeechBoundary,
    SpeechHandlers,
    SpeechProvider,
    SpeechRequest,
    SpeechVoice,
} from './contract';
export { speechChunks, type SpeechChunk } from './chunks';
export {
    clearPaintedWord,
    paintWord,
    projectText,
    revealRange,
    supportsWordHighlight,
    type TextProjection,
} from './dom';
export { wordAtOffset, wordRanges, type WordRange } from './segments';
export {
    defaultVoice,
    englishVoices,
    hasVoiceChoice,
    isEnglishVoice,
    isInternationalVoice,
    resolveVoice,
    type ResolvedVoice,
} from './voices';
export {
    isSpeechRate,
    normalizeSpeechRate,
    SPEECH_RATES,
    speechRateLabel,
    type SpeechRate,
} from './rates';
export {
    BASE_CHARS_PER_SECOND,
    estimatedDuration,
    estimateWordSchedule,
    wordIndexAt,
    type WordTiming,
} from './timing';
export { chooseWordSource, type WordHighlightSource } from './word-source';
