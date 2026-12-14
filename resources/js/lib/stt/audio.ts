/**
 * Reading the learner's own recording as the samples Whisper expects.
 *
 * The browser records compressed audio for size, and Whisper reads uncompressed
 * mono at 16 kHz, so a short answer is decoded and resampled here on the page.
 * Nothing is written to disk and nothing is sent: the samples exist only long
 * enough to be handed to the worker, then they are dropped.
 */

import { TranscriptionError } from './contract';
import { TARGET_SAMPLE_RATE } from './model';

/** The names WebAudio ships under, including the older one Safari still uses. */
type AudioWindow = Window & {
    AudioContext?: typeof AudioContext;
    webkitAudioContext?: typeof AudioContext;
};

let context: AudioContext | null = null;

function listeningContext(): AudioContext {
    const page = window as AudioWindow;
    const Ctor = page.AudioContext ?? page.webkitAudioContext;

    if (Ctor === undefined) {
        throw new TranscriptionError('unsupported');
    }

    const created = context ?? new Ctor();
    context = created;

    return created;
}

/** How many samples one second of target-rate audio holds. */
export function pcmFrameCount(
    durationSeconds: number,
    sampleRate = TARGET_SAMPLE_RATE,
): number {
    return Math.max(1, Math.ceil(durationSeconds * sampleRate));
}

/** The recording as a decoded buffer, ready to be read at any rate. */
async function decode(blob: Blob): Promise<AudioBuffer> {
    if (blob.size === 0) {
        throw new TranscriptionError('audio');
    }

    let buffer: AudioBuffer;

    try {
        buffer = await listeningContext().decodeAudioData(
            await blob.arrayBuffer(),
        );
    } catch {
        throw new TranscriptionError('audio');
    }

    if (buffer.length === 0) {
        throw new TranscriptionError('audio');
    }

    return buffer;
}

/** One mono channel at the rate the model reads, mixed and resampled here. */
async function resample(buffer: AudioBuffer): Promise<Float32Array> {
    const target = new OfflineAudioContext({
        numberOfChannels: 1,
        length: pcmFrameCount(buffer.duration),
        sampleRate: TARGET_SAMPLE_RATE,
    });

    const track = target.createBufferSource();
    track.buffer = buffer;
    track.connect(target.destination);
    track.start();

    const rendered = await target.startRendering();

    return rendered.getChannelData(0);
}

/**
 * Samples the worker will transcribe, or a reason in a kind the screen can
 * explain. A silent take and a file the browser cannot decode both land here as
 * `audio`, because the learner's next step is the same: record again.
 */
export async function samplesFromRecording(blob: Blob): Promise<Float32Array> {
    try {
        return await resample(await decode(blob));
    } catch (error) {
        if (error instanceof TranscriptionError) {
            throw error;
        }

        throw new TranscriptionError('audio');
    }
}

/** Release the decoder once the editor is left. The worker is dropped beside it. */
export function closeListeningContext(): void {
    void context?.close().catch(() => undefined);
    context = null;
}
