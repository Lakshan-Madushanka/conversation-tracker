import type { RecordingAdapter, RecordingHandlers } from './contract';

/** One capture in flight. Starting a second recording is refused, not mixed. */
let active: {
    recorder: MediaRecorder;
    stream: MediaStream;
    track: MediaStreamTrack;
    timer: number;
    handlers: RecordingHandlers;
    settled: boolean;
    chunks: BlobPart[];
    mimeType: string;
    audioContext: AudioContext | null;
    analyser: AnalyserNode | null;
    source: MediaStreamAudioSourceNode | null;
    processor: ScriptProcessorNode | null;
    pcmChunks: Float32Array[];
    sampleRate: number;
    levelFrame: number | null;
} | null = null;

function unsupported(): never {
    throw Object.assign(new Error('unsupported'), {
        name: 'NotSupportedError',
    });
}

function fail(handlers: RecordingHandlers, error: unknown): void {
    const name = error instanceof DOMException ? error.name : '';

    const failure =
        name === 'NotAllowedError' || name === 'SecurityError'
            ? 'denied'
            : name === 'NotFoundError' || name === 'DevicesNotFoundError'
              ? 'no-hardware'
              : name === 'NotReadableError' || name === 'AbortError'
                ? 'interrupted'
                : 'unknown';

    handlers.onError?.(failure);
}

function stopMeter(session: NonNullable<typeof active>): void {
    if (session.levelFrame !== null) {
        window.cancelAnimationFrame(session.levelFrame);
        session.levelFrame = null;
    }

    session.source?.disconnect();
    session.analyser?.disconnect();
    session.processor?.disconnect();

    if (session.audioContext !== null) {
        void session.audioContext.close().catch(() => undefined);
    }

    session.audioContext = null;
    session.analyser = null;
    session.source = null;
    session.processor = null;
}

function mergePcm(chunks: Float32Array[]): Float32Array {
    const length = chunks.reduce((total, chunk) => total + chunk.length, 0);
    const merged = new Float32Array(length);
    let offset = 0;

    for (const chunk of chunks) {
        merged.set(chunk, offset);
        offset += chunk.length;
    }

    return merged;
}

function wavFromPcm(samples: Float32Array, sampleRate: number): Blob {
    const buffer = new ArrayBuffer(44 + samples.length * 2);
    const view = new DataView(buffer);

    const writeString = (offset: number, value: string): void => {
        for (let index = 0; index < value.length; index += 1) {
            view.setUint8(offset + index, value.charCodeAt(index));
        }
    };

    writeString(0, 'RIFF');
    view.setUint32(4, 36 + samples.length * 2, true);
    writeString(8, 'WAVE');
    writeString(12, 'fmt ');
    view.setUint32(16, 16, true);
    view.setUint16(20, 1, true);
    view.setUint16(22, 1, true);
    view.setUint32(24, sampleRate, true);
    view.setUint32(28, sampleRate * 2, true);
    view.setUint16(32, 2, true);
    view.setUint16(34, 16, true);
    writeString(36, 'data');
    view.setUint32(40, samples.length * 2, true);

    let offset = 44;
    for (let index = 0; index < samples.length; index += 1) {
        const sample = Math.max(-1, Math.min(1, samples[index]));
        view.setInt16(
            offset,
            sample < 0 ? sample * 0x8000 : sample * 0x7fff,
            true,
        );
        offset += 2;
    }

    return new Blob([buffer], { type: 'audio/wav' });
}

/** Stop the live capture and hand its audio back through `onStopped`. */
function finish(discard: boolean): void {
    if (active === null || active.settled) {
        return;
    }

    const session = active;
    session.settled = true;
    active = null;

    window.clearInterval(session.timer);
    stopMeter(session);
    session.stream.getTracks().forEach((track) => track.stop());

    if (session.recorder.state !== 'inactive') {
        if (discard) {
            session.recorder.ondataavailable = null;
            session.recorder.onstop = null;
        }

        session.recorder.stop();
    }
}

/**
 * The only recording adapter this version ships: the browser's own microphone
 * capture. Audio is collected into an in-memory Blob and never leaves the
 * page - no upload, no storage, no analysis.
 */
export function createBrowserRecorder(): RecordingAdapter {
    return {
        isSupported: (): boolean =>
            typeof navigator !== 'undefined' &&
            typeof window !== 'undefined' &&
            'MediaRecorder' in window &&
            typeof navigator.mediaDevices?.getUserMedia === 'function',

        isSecureContext: (): boolean =>
            typeof window === 'undefined' || window.isSecureContext,

        hasMicrophone(): boolean {
            return (
                typeof navigator.mediaDevices?.enumerateDevices === 'function'
            );
        },

        isRecording: (): boolean =>
            active !== null && active.recorder.state === 'recording',

        isPaused: (): boolean =>
            active !== null && active.recorder.state === 'paused',

        start(limitSeconds: number, handlers: RecordingHandlers): void {
            if (active !== null || !this.isSupported()) {
                return;
            }

            navigator.mediaDevices
                .getUserMedia({ audio: true })
                .then((stream) => {
                    if (typeof MediaRecorder === 'undefined') {
                        stream.getTracks().forEach((track) => track.stop());
                        unsupported();
                    }

                    const track = stream.getAudioTracks()[0];
                    const chunks: BlobPart[] = [];
                    const recorder = new MediaRecorder(stream);

                    recorder.ondataavailable = (event): void => {
                        if (event.data.size > 0) {
                            chunks.push(event.data);
                        }
                    };

                    recorder.onstop = (): void => {
                        handlers.onStopped?.(
                            new Blob(chunks, { type: recorder.mimeType }),
                        );
                    };

                    track.addEventListener('ended', () => {
                        if (active?.settled === false) {
                            handlers.onInterrupted?.();
                            finish(false);
                        }
                    });

                    let elapsedMs = 0;
                    const timer = window.setInterval(() => {
                        if (
                            active === null ||
                            active.recorder.state !== 'recording'
                        ) {
                            return;
                        }

                        elapsedMs += 500;
                        handlers.onTick?.(Math.round(elapsedMs / 1000));

                        if (elapsedMs >= limitSeconds * 1000) {
                            handlers.onLimit?.();
                        }
                    }, 500);

                    const session: NonNullable<typeof active> = {
                        recorder,
                        stream,
                        track,
                        timer,
                        handlers,
                        settled: false,
                        chunks,
                        mimeType: recorder.mimeType,
                        audioContext: null,
                        analyser: null,
                        source: null,
                        processor: null,
                        pcmChunks: [],
                        sampleRate: 16000,
                        levelFrame: null,
                    };

                    active = session;

                    try {
                        const AudioContextClass =
                            window.AudioContext ||
                            (
                                window as unknown as {
                                    webkitAudioContext?: typeof AudioContext;
                                }
                            ).webkitAudioContext;

                        if (AudioContextClass !== undefined) {
                            const audioContext = new AudioContextClass();
                            const analyser = audioContext.createAnalyser();
                            analyser.fftSize = 256;
                            analyser.smoothingTimeConstant = 0.7;
                            const source =
                                audioContext.createMediaStreamSource(stream);
                            source.connect(analyser);

                            // Capture PCM for live transcription snapshots (on-device only).
                            const processor =
                                audioContext.createScriptProcessor(4096, 1, 1);
                            processor.onaudioprocess = (event): void => {
                                if (
                                    active !== session ||
                                    session.recorder.state !== 'recording'
                                ) {
                                    return;
                                }

                                const input =
                                    event.inputBuffer.getChannelData(0);
                                session.pcmChunks.push(new Float32Array(input));
                            };
                            source.connect(processor);
                            processor.connect(audioContext.destination);

                            session.audioContext = audioContext;
                            session.analyser = analyser;
                            session.source = source;
                            session.processor = processor;
                            session.sampleRate = audioContext.sampleRate;

                            const data = new Uint8Array(
                                analyser.frequencyBinCount,
                            );
                            const report = (): void => {
                                if (
                                    active !== session ||
                                    session.analyser === null
                                ) {
                                    return;
                                }

                                session.analyser.getByteTimeDomainData(data);
                                let sum = 0;
                                for (
                                    let index = 0;
                                    index < data.length;
                                    index += 1
                                ) {
                                    const value = (data[index] - 128) / 128;
                                    sum += value * value;
                                }

                                const level = Math.min(
                                    1,
                                    Math.sqrt(sum / data.length) * 4,
                                );
                                handlers.onLevel?.(level);
                                session.levelFrame =
                                    window.requestAnimationFrame(report);
                            };

                            session.levelFrame =
                                window.requestAnimationFrame(report);
                        }
                    } catch {
                        // No animation/PCM preview is fine; recording still works.
                    }

                    recorder.start(1000);
                    handlers.onStarted?.();
                })
                .catch((error: unknown) => {
                    fail(handlers, error);
                });
        },

        pause(): void {
            if (active === null || active.recorder.state !== 'recording') {
                return;
            }

            active.recorder.pause();
            active.handlers.onPaused?.();
        },

        resume(): void {
            if (active === null || active.recorder.state !== 'paused') {
                return;
            }

            void active.audioContext?.resume().catch(() => undefined);
            active.recorder.resume();
            active.handlers.onResumed?.();
        },

        stop(): void {
            finish(false);
        },

        discard(): void {
            finish(true);
        },

        snapshot(): Blob | null {
            if (active === null) {
                return null;
            }

            if (active.pcmChunks.length > 0) {
                return wavFromPcm(
                    mergePcm(active.pcmChunks),
                    active.sampleRate,
                );
            }

            if (active.chunks.length === 0) {
                return null;
            }

            return new Blob(active.chunks.slice(), { type: active.mimeType });
        },

        permissionState(): Promise<PermissionState | 'unknown'> {
            if (
                typeof navigator === 'undefined' ||
                !('permissions' in navigator)
            ) {
                return Promise.resolve('unknown');
            }

            return navigator.permissions
                .query({ name: 'microphone' } as PermissionDescriptor)
                .then((status) => status.state)
                .catch(() => 'unknown');
        },
    };
}
