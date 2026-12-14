/**
 * The parts of talkinghead 1.8 the app uses. The package ships JavaScript with
 * no types, and this project only drives blendshapes and the render loop, so
 * the declaration stays deliberately small.
 */
declare module '@met4citizen/talkinghead' {
    export interface TalkingHeadAvatarMorph {
        realtime?: number | null;
        needsUpdate?: boolean;
    }

    export class TalkingHead {
        constructor(node: HTMLElement, options?: Record<string, unknown>);
        mtAvatar: Record<string, TalkingHeadAvatarMorph>;
        showAvatar(options: Record<string, unknown>): Promise<void>;
        start(): void;
        stop(): void;
        dispose(): void;
        lookAtCamera(ms: number): void;
        speakWithHands(delay: number, probability: number): void;
    }
}
