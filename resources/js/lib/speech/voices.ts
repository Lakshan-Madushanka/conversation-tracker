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

/** The result of matching a saved preference against this device's voices. */
export interface ResolvedVoice {
    /** The voice playback should use, or null when the device has no English voice. */
    voice: SpeechVoice | null;
    /**
     * A plain notice when the app could not use the learner's first choice.
     * It is null when the chosen voice, or International English, is available.
     */
    fallbackNotice: string | null;
}

/**
 * Resolve a saved voice id against the voices the device offers now.
 *
 * A voice that is still installed is used as chosen. A voice that has
 * disappeared, or a device with no International English, falls back to the
 * best English voice and returns a notice saying so.
 */
export function resolveVoice(
    voices: SpeechVoice[],
    preferredId: string | null,
): ResolvedVoice {
    const english = englishVoices(voices);

    if (preferredId !== null) {
        const chosen = english.find((voice) => voice.id === preferredId);

        if (chosen !== undefined) {
            return { voice: chosen, fallbackNotice: null };
        }
    }

    const fallback = english[0] ?? null;

    if (fallback === null) {
        return { voice: null, fallbackNotice: null };
    }

    if (preferredId !== null) {
        return {
            voice: fallback,
            fallbackNotice: `The voice you chose is not available on this device. Using ${fallback.name} instead.`,
        };
    }

    if (isInternationalVoice(fallback)) {
        return { voice: fallback, fallbackNotice: null };
    }

    return {
        voice: fallback,
        fallbackNotice: `International English is not available on this device. Using ${fallback.name} instead.`,
    };
}

/** Whether the device offers more than one English voice worth choosing between. */
export function hasVoiceChoice(voices: SpeechVoice[]): boolean {
    return englishVoices(voices).length > 1;
}
