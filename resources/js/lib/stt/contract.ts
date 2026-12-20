/**
 * The contract every screen depends on for turning speech into words.
 *
 * Transcription runs on the learner's device: the recording is decoded here and
 * handed to a local model, and nothing is uploaded. The app stores no audio and
 * no transcript of the audio itself, only the words the learner keeps as their
 * answer. A screen asks for a transcript and either gets text or a reason in a
 * kind it can explain; it never handles a model file or a worker message.
 */

/** Why a transcript could not be produced, in a kind the app can explain. */
export type TranscriptionFailure =
    /** This browser cannot run the model at all. */
    | 'unsupported'
    /** The model could not be fetched or started on this device. */
    | 'model'
    /** The recording could not be read as audio. */
    | 'audio'
    /** The learner or the page cancelled the transcription. */
    | 'cancelled';

export class TranscriptionError extends Error {
    public constructor(
        readonly reason: TranscriptionFailure,
        readonly detail?: string,
    ) {
        super(
            detail
                ? `Transcription failed: ${reason}: ${detail}`
                : `Transcription failed: ${reason}`,
        );
        this.name = 'TranscriptionError';
    }
}

/** What the learner is waiting on, and how far along it is. */
export interface TranscriptionProgress {
    /** `loading` is a one-time download; `transcribing` runs on every answer. */
    stage: 'loading' | 'transcribing';
    /** 0..1, or null when the work has no measurable end yet. */
    ratio: number | null;
}

/** A source of transcripts from recorded audio, chosen in one place. */
export interface TranscriptionAdapter {
    /** Whether this browser can transcribe at all, before any download. */
    isSupported(): boolean;
    /** Words the learner spoke, from an in-memory recording. Never uploaded. */
    transcribe(
        blob: Blob,
        onProgress?: (progress: TranscriptionProgress) => void,
    ): Promise<string>;
    /** Release the model and the worker holding it. */
    dispose(): void;
}
