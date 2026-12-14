/**
 * The words the transcription worker and the page exchange.
 *
 * Kept apart from both sides so the shape can be checked in one place, and so a
 * message that arrives from anywhere else is refused rather than trusted. Audio
 * crosses as plain 16 kHz samples: the recording itself is never sent anywhere
 * and never kept.
 */

/** Transcribe these samples. `id` ties the answer back to the caller waiting. */
export interface TranscribeCommand {
    type: 'transcribe';
    id: number;
    pcm: Float32Array;
}

/** Drop the loaded model; the worker is about to be released. */
export interface ReleaseCommand {
    type: 'release';
}

export type WorkerCommand = TranscribeCommand | ReleaseCommand;

/** The model is being fetched or compiled. `ratio` is null while it is unknown. */
export interface LoadingEvent {
    type: 'loading';
    ratio: number | null;
}

/** The model is ready and the audio is being read. */
export interface TranscribingEvent {
    type: 'transcribing';
}

export interface ResultEvent {
    type: 'result';
    id: number;
    text: string;
}

/** An unnumbered failure is the model's own: nothing is being transcribed. */
export interface FailureEvent {
    type: 'error';
    id: number | null;
    message: string;
}

export type WorkerEvent =
    | LoadingEvent
    | TranscribingEvent
    | ResultEvent
    | FailureEvent;

export function transcribeCommand(
    id: number,
    pcm: Float32Array,
): TranscribeCommand {
    return { type: 'transcribe', id, pcm };
}

/** Only a message this side understands is acted on. */
export function isWorkerEvent(value: unknown): value is WorkerEvent {
    if (typeof value !== 'object' || value === null) {
        return false;
    }

    const event = value as Record<string, unknown>;

    switch (event.type) {
        case 'loading':
            return event.ratio === null || typeof event.ratio === 'number';
        case 'transcribing':
            return true;
        case 'result':
            return (
                typeof event.id === 'number' && typeof event.text === 'string'
            );
        case 'error':
            return (
                (event.id === null || typeof event.id === 'number') &&
                typeof event.message === 'string'
            );
        default:
            return false;
    }
}
