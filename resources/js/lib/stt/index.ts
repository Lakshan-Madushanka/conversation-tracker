/**
 * The single place the app chooses how speech becomes words.
 *
 * Screens import from here rather than from a browser API, the way they do for
 * recording and for the avatar. Swapping the model, or the worker that runs it,
 * means writing another adapter and changing the one line below — no screen and
 * no privacy rule changes. Transcription is on-device in every case: there is no
 * adapter that uploads.
 */

import { createWhisperTranscriber } from './browser-whisper';
import type { TranscriptionAdapter } from './contract';

let adapter: TranscriptionAdapter | null = null;

/** The transcription source every screen shares. */
export function getTranscriber(): TranscriptionAdapter {
    adapter ??= createWhisperTranscriber();

    return adapter;
}

/**
 * Replace the adapter, for a test double or a different model. The one being
 * replaced is released first, so a swap cannot leave a worker holding a model.
 */
export function setTranscriber(next: TranscriptionAdapter | null): void {
    if (next !== adapter) {
        adapter?.dispose();
    }

    adapter = next;
}

/**
 * Let go of a model this page loaded, without starting one that never was.
 *
 * The editor calls this when the learner leaves: holding a model in memory for a
 * tab that is no longer answering anything is a cost with no benefit.
 */
export function releaseTranscriber(): void {
    adapter?.dispose();
    adapter = null;
}

export { MODEL_DOWNLOAD_HINT_MB, whisperModelId } from './model';
export { TranscriptionError } from './contract';
export type {
    TranscriptionAdapter,
    TranscriptionFailure,
    TranscriptionProgress,
} from './contract';
