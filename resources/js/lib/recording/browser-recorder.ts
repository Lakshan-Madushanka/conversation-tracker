import type { RecordingAdapter, RecordingHandlers } from './contract';

/** One capture in flight. Starting a second recording is refused, not mixed. */
let active: {
    recorder: MediaRecorder;
    stream: MediaStream;
    track: MediaStreamTrack;
    timer: number;
    handlers: RecordingHandlers;
    settled: boolean;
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

/** Stop the live capture and hand its audio back through `onStopped`. */
function finish(): void {
    if (active === null || active.settled) {
        return;
    }

    const session = active;
    session.settled = true;
    active = null;

    window.clearInterval(session.timer);
    session.stream.getTracks().forEach((track) => track.stop());

    if (session.recorder.state !== 'inactive') {
        session.recorder.stop();
    }
}

/**
 * The only recording adapter this version ships: the browser's own microphone
 * capture. Audio is collected into an in-memory Blob and never leaves the
 * page — no upload, no storage, no analysis.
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
            // A browser that exposes no way to look is not refused outright;
            // the permission request itself becomes the honest answer.
            return (
                typeof navigator.mediaDevices?.enumerateDevices === 'function'
            );
        },

        isRecording: (): boolean => active !== null,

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
                            finish();
                        }
                    });

                    // A half-second tick is enough to keep the remaining time
                    // honest without a per-frame timer.
                    let elapsedMs = 0;
                    const timer = window.setInterval(() => {
                        if (active === null) {
                            return;
                        }

                        elapsedMs += 500;
                        handlers.onTick?.(Math.round(elapsedMs / 1000));

                        if (elapsedMs >= limitSeconds * 1000) {
                            handlers.onLimit?.();
                        }
                    }, 500);

                    active = {
                        recorder,
                        stream,
                        track,
                        timer,
                        handlers,
                        settled: false,
                    };

                    recorder.start();
                    handlers.onStarted?.();
                })
                .catch((error: unknown) => {
                    fail(handlers, error);
                });
        },

        stop(): void {
            finish();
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
