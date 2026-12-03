/**
 * The single place the app chooses how it records.
 *
 * Screens and composables import from here, never from a browser API. A
 * different capture source later means writing another adapter and replacing
 * the one line below; no screen and no privacy rule changes.
 *
 * Takes live in a page-visit registry only: the audio is an in-memory Blob,
 * never sent to the server, stored, or exported.
 */

import { createBrowserRecorder } from './browser-recorder';
import type { RecordingAdapter } from './contract';

/** How long one accidental recording may run before it stops itself. */
export const DEFAULT_RECORDING_LIMIT_SECONDS = 120;

let adapter: RecordingAdapter | null = null;

/** The recording source every screen shares. */
export function getRecorder(): RecordingAdapter {
    adapter ??= createBrowserRecorder();

    return adapter;
}

/**
 * Replace the adapter, for a test double or a future capture source. Stops
 * the live recording first, so a swap can never leave two microphones open.
 */
export function setRecorder(next: RecordingAdapter | null): void {
    adapter?.stop();
    adapter = next;
}

/**
 * Seconds still allowed, floored so a learner never sees time left run below
 * zero while the limit is being reached.
 */
export function recordSecondsLeft(
    limitSeconds: number,
    elapsedSeconds: number,
): number {
    return Math.max(0, limitSeconds - elapsedSeconds);
}

/** Formats seconds as `m:ss` for the visible countdown. */
export function formatRecordTime(seconds: number): string {
    const safe = Math.max(0, Math.floor(seconds));

    return `${Math.floor(safe / 60)}:${String(safe % 60).padStart(2, '0')}`;
}

const takes = new Map<string, Blob>();

/** Remember a take for the rest of this visit, under the caller's key. */
export function storeEphemeralTake(key: string, blob: Blob): void {
    takes.set(key, blob);
}

/** The take this visit already holds for that key, if any. */
export function fetchEphemeralTake(key: string): Blob | undefined {
    return takes.get(key);
}

/** Forget a take; the browser releases its memory once any URL is revoked. */
export function dropEphemeralTake(key: string): void {
    takes.delete(key);
}

/** The one recording allowed to play at a time, across the whole page. */
let activeAudio: HTMLAudioElement | null = null;
let activeUrl: string | null = null;

function retire(audio: HTMLAudioElement, url: string): void {
    if (activeAudio === audio) {
        activeAudio = null;
        activeUrl = null;
    }

    URL.revokeObjectURL(url);
}

/**
 * Play a held take from memory and return its element, so the caller can
 * follow it. Any other take stops first: two recordings never overlap, and a
 * press is the only way playback starts. `onStopped` runs when the take stops,
 * however it stopped, and the take's memory is released beside it.
 */
export function playEphemeralTake(
    blob: Blob,
    onStopped: () => void = () => {},
): HTMLAudioElement {
    const previous = activeAudio;
    const previousUrl = activeUrl;

    if (previous !== null && previousUrl !== null) {
        activeAudio = null;
        activeUrl = null;
        previous.pause();
        URL.revokeObjectURL(previousUrl);
    }

    const url = URL.createObjectURL(blob);
    const audio = new Audio(url);
    activeAudio = audio;
    activeUrl = url;

    audio.onpause = (): void => {
        onStopped();
        retire(audio, url);
    };

    audio.onended = (): void => {
        onStopped();
        retire(audio, url);
    };

    void audio.play().catch(() => {
        retire(audio, url);
    });

    return audio;
}

/** Stop the take playing right now, if there is one. */
export function stopEphemeralPlayback(): void {
    activeAudio?.pause();
}

/**
 * Forget every held take for this visit. Used when a review is left or
 * finished, so no recording outlives the page that made it.
 */
export function clearEphemeralTakes(): void {
    stopEphemeralPlayback();
    takes.clear();
}

export type {
    RecordingAdapter,
    RecordingFailure,
    RecordingHandlers,
} from './contract';
