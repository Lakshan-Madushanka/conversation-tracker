/**
 * Choosing the voice read-aloud starts with.
 *
 * The browser lists whatever the device has installed, in no particular
 * order. International English is preferred where it exists; any other
 * English voice is the fallback, so the learner always hears an English model
 * before a voice in another language.
 */

import type { SpeechVoice } from './contract';

/** The English used for a clear, neutral reading model. */
const INTERNATIONAL_TAG = 'en-gb';

/** Normalises a language tag so `en_GB`, `EN-gb` and `en-GB` match. */
function normaliseTag(tag: string): string {
    return tag.replaceAll('_', '-').toLowerCase();
}

/** Whether a voice is English, whatever region it comes from. */
export function isEnglishVoice(voice: SpeechVoice): boolean {
    return normaliseTag(voice.lang).startsWith('en');
}

/** Whether a voice is the preferred International English model. */
export function isInternationalVoice(voice: SpeechVoice): boolean {
    return normaliseTag(voice.lang) === INTERNATIONAL_TAG;
}

/**
 * The English voices the learner can choose from, with International English
 * first and the platform default breaking ties.
 */
export function englishVoices(voices: SpeechVoice[]): SpeechVoice[] {
    return voices.filter(isEnglishVoice).toSorted((left, right) => {
        if (isInternationalVoice(left) !== isInternationalVoice(right)) {
            return isInternationalVoice(left) ? -1 : 1;
        }

        if (left.default !== right.default) {
            return left.default ? -1 : 1;
        }

        return left.name.localeCompare(right.name);
    });
}

/**
 * The voice playback should use: International English when the device has
 * it, otherwise the first English voice; `null` when the device has none.
 */
export function defaultVoice(voices: SpeechVoice[]): SpeechVoice | null {
    return englishVoices(voices)[0] ?? null;
}
