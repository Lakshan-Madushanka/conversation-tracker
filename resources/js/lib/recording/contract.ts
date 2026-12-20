/**
 * The one recording contract every screen depends on.
 *
 * The app captures audio on the device only. A different capture source can be
 * added later by writing another adapter for this interface and choosing it in
 * `index.ts`; no screen needs to change. The adapter never uploads anything,
 * and the app stores no audio.
 */

/** Why a recording could not be made, in a kind the app can explain. */
export type RecordingFailure =
    | 'denied'
    | 'no-hardware'
    | 'unsupported'
    | 'insecure'
    | 'interrupted'
    | 'unknown';

/** The events the adapter sends while a recording runs. */
export interface RecordingHandlers {
    /** Capture is live, so the learner can see the microphone is on. */
    onStarted?: () => void;
    /** Roughly once a second while recording, with the seconds elapsed. */
    onTick?: (elapsedSeconds: number) => void;
    /** The learner's own time limit has been reached; stop before it. */
    onLimit?: () => void;
    /** Capture ended on its own (an interruption); nothing was recorded. */
    onInterrupted?: () => void;
    /** Capture could not run or stopped with a fault. */
    onError?: (failure: RecordingFailure) => void;
    /** Recording finished and the audio is handed over, on the device only. */
    onStopped?: (blob: Blob) => void;
    /** Live microphone level, 0..1, for a local-only speaking indicator. */
    onLevel?: (level: number) => void;
    /** Recording was paused by the learner. */
    onPaused?: () => void;
    /** Recording resumed after a pause. */
    onResumed?: () => void;
}

/** A source of microphone recordings, chosen in one place. */
export interface RecordingAdapter {
    /** Whether this browser can capture microphone audio at all. */
    isSupported(): boolean;
    /** Whether the page runs where the browser allows microphone access. */
    isSecureContext(): boolean;
    /** Whether the device appears to have a microphone to use. */
    hasMicrophone(): boolean;
    /** Whether capture is live right now. */
    isRecording(): boolean;
    /** Whether capture is live but paused. */
    isPaused(): boolean;
    /** Ask for the microphone and start capturing. A recording is already running means no-op. */
    start(limitSeconds: number, handlers: RecordingHandlers): void;
    /** Pause the live capture without discarding what was recorded. */
    pause(): void;
    /** Resume a paused capture. */
    resume(): void;
    /** Stop the live capture and deliver its audio through `onStopped`. */
    stop(): void;
    /** Stop the live capture and throw the audio away. */
    discard(): void;
    /** A snapshot of the audio recorded so far, or null when none exists. */
    snapshot(): Blob | null;
    /** The microphone permission as far as the browser will say. */
    permissionState(): Promise<PermissionState | 'unknown'>;
}
