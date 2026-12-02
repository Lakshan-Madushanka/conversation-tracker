/**
 * The one speech-playback contract every screen depends on.
 *
 * The app ships only the browser's built-in synthesis today. A recorded or
 * hosted provider can be added later by writing another adapter for this
 * interface and choosing it in `index.ts`; no screen needs to change.
 */

/** A voice the playback provider can speak with. */
export interface SpeechVoice {
    /** Stable id from the provider, used to ask for this voice again. */
    id: string;
    name: string;
    /** BCP 47 language tag, such as `en-GB`. */
    lang: string;
    /** True when the voice is generated on the device rather than over a network. */
    local: boolean;
    /** Whether the platform marks this as its default voice. */
    default: boolean;
}

/** What the learner asked to hear. */
export interface SpeechRequest {
    text: string;
    /** The chosen voice, or null to let the provider choose. */
    voice: SpeechVoice | null;
    /** A multiplier such as 0.75, 1 or 1.25. */
    rate: number;
}

/** Where the provider says the word it is speaking sits in the text. */
export interface SpeechBoundary {
    /** Character offset from the start of the text handed to `speak()`. */
    charIndex: number;
    /** The length the provider reported, which may be zero. */
    charLength: number;
}

export interface SpeechHandlers {
    onStart?: () => void;
    onBoundary?: (boundary: SpeechBoundary) => void;
    onEnd?: () => void;
    onError?: (message: string) => void;
}

/** A provider-agnostic playback source. */
export interface SpeechProvider {
    /** Whether the browser can speak at all. */
    isSupported(): boolean;
    /**
     * Whether the provider reports where each spoken word begins.
     *
     * A provider that cannot answer this still speaks; the app then leaves the
     * text unhighlighted and says so, instead of guessing where the voice is.
     */
    supportsWordBoundaries(): boolean;
    /** The voices available right now; may be empty until the platform loads them. */
    voices(): SpeechVoice[];
    /** Speak one part of a text. The part ends through a handler. */
    speak(request: SpeechRequest, handlers: SpeechHandlers): void;
    /** Pause the part being spoken, keeping its place. Silence is ignored. */
    pause(): void;
    /** Carry on from where `pause()` stopped. No pause means nothing happens. */
    resume(): void;
    /** Stop whatever is speaking. A provider that is not speaking ignores it. */
    stop(): void;
    /** Listen for voices arriving or changing. Returns an unsubscribe function. */
    subscribe(listener: () => void): () => void;
}
