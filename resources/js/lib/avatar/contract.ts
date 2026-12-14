/** The small surface the prototype page uses, so the 3D library stays out of it. */
import type { AvatarAsset } from './asset';

export interface AvatarHandle {
    /** Glance at the learner and maybe lift a hand for this sentence. */
    beginSpeech(): void;
    /** Mouth the word for roughly the given duration. */
    speakWord(word: string, durationMs: number): void;
    /** Close the mouth and cancel any word in progress. */
    endSpeech(): void;
    /** Stop the render loop and release WebGL resources. */
    dispose(): void;
}

export interface AvatarOptions {
    container: HTMLElement;
    asset: AvatarAsset;
    /** Keep the head and hands still; the mouth still moves. */
    reducedMotion?: boolean;
}
