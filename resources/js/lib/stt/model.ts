/**
 * Which speech model runs on the device, and what it takes to get it.
 *
 * The model is an install choice rather than a code choice: a host without
 * outbound access to the CDN, or a learner on a metered connection, can point at
 * a smaller or self-hosted copy. Whisper reads 16 kHz mono audio and the English
 * variants are the ones this app needs, so the default is the smallest model
 * that still keeps up with a fluent learner.
 */

/** Whisper samples at 16 kHz, so audio is resampled to this before it is read. */
export const TARGET_SAMPLE_RATE = 16_000;

/** The model used unless the installation names another one. */
export const DEFAULT_WHISPER_MODEL = 'Xenova/whisper-base.en';

/** Roughly what the default model costs the learner's bandwidth, once. */
export const MODEL_DOWNLOAD_HINT_MB = 100;

/** The learner's own speech is English; naming it keeps short answers on track. */
export const TRANSCRIPTION_LANGUAGE = 'en';

export function whisperModelId(): string {
    const configured = import.meta.env.VITE_WHISPER_MODEL;

    return typeof configured === 'string' && configured.trim() !== ''
        ? configured.trim()
        : DEFAULT_WHISPER_MODEL;
}
