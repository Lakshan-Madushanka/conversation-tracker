/**
 * Driving a TalkingHead avatar without its text-to-speech.
 *
 * TalkingHead normally speaks through a hosted TTS service and lip-syncs from
 * the word timings that service returns. The app must not send audio or text
 * to a speech service, so this driver never uses `speakText`. It instead sets
 * the avatar's viseme blendshapes directly, on the timing the speech layer
 * already has, and lets the browser's own voice be the only sound.
 */

import type { AvatarHandle, AvatarOptions } from './contract';
import { OCULUS_VISEMES, visemeTimeline, type OculusViseme } from './visemes';

interface MorphTarget {
    realtime?: number | null;
    needsUpdate?: boolean;
}

export interface TalkingHeadLike {
    mtAvatar: Record<string, MorphTarget>;
    showAvatar(options: Record<string, unknown>): Promise<void>;
    start(): void;
    stop(): void;
    dispose(): void;
    lookAtCamera(ms: number): void;
    speakWithHands(delay: number, probability: number): void;
}

export type TalkingHeadConstructor = new (
    node: HTMLElement,
    options?: Record<string, unknown>,
) => TalkingHeadLike;

/** A visible mouth shape without over-opening the jaw. */
const VISEME_WEIGHT = 0.6;

/** How often a sentence is given a hand gesture. */
const GESTURE_CHANCE = 0.7;

function writeViseme(head: TalkingHeadLike, viseme: OculusViseme | null): void {
    for (const name of OCULUS_VISEMES) {
        const target = head.mtAvatar[`viseme_${name}`];

        if (target === undefined) {
            continue;
        }

        target.realtime = name === viseme ? VISEME_WEIGHT : 0;
        target.needsUpdate = true;
    }
}

/**
 * Create and show the avatar, resolving only when it can be spoken for.
 *
 * A failure while loading is passed back to the caller so the page can keep
 * reading the sentence without a 3D model.
 */
export async function createTalkingHeadAvatar(
    AvatarClass: TalkingHeadConstructor,
    options: AvatarOptions,
): Promise<AvatarHandle> {
    const still = options.reducedMotion === true;
    const { framing } = options.asset;
    const head = new AvatarClass(options.container, {
        cameraView: framing.cameraView,
        cameraDistance: framing.cameraDistance,
        cameraRotateEnable: false,
        cameraPanEnable: false,
        cameraZoomEnable: false,
        lipsyncModules: [],
        avatarMood: 'neutral',
        modelPixelRatio: 1,
        modelFPS: 30,
        avatarIdleHeadMove: still ? 0 : 0.5,
        avatarSpeakingHeadMove: still ? 0 : 0.5,
        avatarIdleEyeContact: still ? 1 : 0.2,
        avatarSpeakingEyeContact: still ? 1 : 0.5,
    });

    let disposed = false;
    let mouthTimer: number | null = null;

    function clearMouthTimer(): void {
        if (mouthTimer !== null) {
            window.clearTimeout(mouthTimer);
            mouthTimer = null;
        }
    }

    try {
        await head.showAvatar({
            url: options.asset.url,
            body: 'F',
            avatarMood: 'neutral',
        });

        head.start();
    } catch (error) {
        head.stop();
        head.dispose();

        throw error;
    }

    const handle: AvatarHandle = {
        beginSpeech(): void {
            if (disposed || still) {
                return;
            }

            head.lookAtCamera(500);
            head.speakWithHands(0, GESTURE_CHANCE);
        },

        speakWord(word: string, durationMs: number): void {
            if (disposed) {
                return;
            }

            clearMouthTimer();

            const frames = visemeTimeline(word, durationMs);

            if (frames.length === 0) {
                writeViseme(head, null);

                return;
            }

            let index = 0;

            function tick(): void {
                if (disposed) {
                    return;
                }

                const frame = frames[index];

                if (frame === undefined) {
                    writeViseme(head, null);

                    return;
                }

                writeViseme(head, frame.viseme);
                index += 1;

                const nextAt = frames[index]?.at ?? durationMs;

                mouthTimer = window.setTimeout(
                    tick,
                    Math.max(40, nextAt - frame.at),
                );
            }

            tick();
        },

        endSpeech(): void {
            if (disposed) {
                return;
            }

            clearMouthTimer();
            writeViseme(head, null);
        },

        dispose(): void {
            if (disposed) {
                return;
            }

            disposed = true;
            clearMouthTimer();
            head.stop();
            head.dispose();
        },
    };

    return handle;
}
