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
    isEnglishVoice,
    isInternationalVoice,
} from './voices';
