/**
 * The page's side of in-browser transcription.
 *
 * One worker holds the model for the whole visit: it starts on the first answer
 * a learner chooses to speak and is released when the editor is left. Answers are
 * read one at a time, because a half-loaded model shared by two calls only makes
 * both of them slower. The recording is decoded on the page and handed over as
 * samples, so the audio never leaves the device and never outlives the call.
 */

import { closeListeningContext, samplesFromRecording } from './audio';
import {
    TranscriptionError,
    type TranscriptionAdapter,
    type TranscriptionProgress,
} from './contract';
import { isWorkerEvent, transcribeCommand, type WorkerEvent } from './protocol';
import InlineWhisperWorker from './whisper-worker.ts?worker&inline';

/**
 * Vite serves dev workers from its own origin, which `new Worker` rejects.
 * A same-origin blob worker can import that module with CORS instead; builds
 * keep using the inlined bundle.
 */
function createWhisperWorker(): Worker {
    if (!import.meta.env.DEV) {
        return new InlineWhisperWorker();
    }

    const directory = import.meta.url.slice(
        0,
        import.meta.url.lastIndexOf('/') + 1,
    );
    const moduleUrl = `${directory}whisper-worker.ts?worker_file&type=module`;
    const bootstrap = new Blob([`import ${JSON.stringify(moduleUrl)};`], {
        type: 'text/javascript',
    });

    return new Worker(URL.createObjectURL(bootstrap), { type: 'module' });
}

interface Waiter {
    onProgress?: (progress: TranscriptionProgress) => void;
    resolve: (text: string) => void;
    reject: (error: unknown) => void;
}

const TRANSCRIPTION_TIMEOUT_MS = 180_000;

export function createWhisperTranscriber(): TranscriptionAdapter {
    let worker: Worker | null = null;
    let queue: Promise<unknown> = Promise.resolve();
    let nextId = 1;
    const waiters = new Map<number, Waiter>();

    const fail = (error: unknown): void => {
        for (const waiter of waiters.values()) {
            waiter.reject(
                error instanceof TranscriptionError
                    ? error
                    : new TranscriptionError(
                          'model',
                          error instanceof Error
                              ? error.message
                              : String(error),
                      ),
            );
        }

        waiters.clear();
    };

    const onEvent = (event: WorkerEvent): void => {
        if (event.type === 'loading') {
            for (const waiter of waiters.values()) {
                waiter.onProgress?.({
                    stage: 'loading',
                    ratio: event.ratio,
                });
            }

            return;
        }

        if (event.type === 'transcribing') {
            for (const waiter of waiters.values()) {
                waiter.onProgress?.({ stage: 'transcribing', ratio: null });
            }

            return;
        }

        const waiter = event.id === null ? undefined : waiters.get(event.id);

        if (event.type === 'error') {
            // Nothing this side can do about a model that will not load or read,
            // and the learner is not asked to record again for it.
            if (event.id !== null) {
                waiters.delete(event.id);
            }

            const detail =
                typeof event.message === 'string' ? event.message : undefined;
            if (event.id === null) {
                fail(new TranscriptionError('model', detail));
            } else {
                waiter?.reject(new TranscriptionError('model', detail));
            }

            return;
        }

        waiters.delete(event.id);
        waiter?.resolve(event.text.trim());
    };

    const listening = (): Worker => {
        if (worker !== null) {
            return worker;
        }

        const created = createWhisperWorker();

        created.onmessage = (message: MessageEvent<unknown>): void => {
            if (isWorkerEvent(message.data)) {
                onEvent(message.data);
            }
        };

        created.onerror = (event): void => {
            created.terminate();
            worker = null;
            fail(
                new TranscriptionError(
                    'model',
                    event.message || 'Speech worker failed to start.',
                ),
            );
        };

        worker = created;

        return created;
    };

    return {
        isSupported: (): boolean =>
            typeof window !== 'undefined' &&
            typeof Worker !== 'undefined' &&
            typeof OfflineAudioContext !== 'undefined' &&
            typeof AudioContext !== 'undefined',

        transcribe: (blob, onProgress) => {
            if (!blob.size) {
                return Promise.reject(new TranscriptionError('audio'));
            }

            // One answer at a time: the model is single-threaded work, and a
            // learner who presses Record twice in a row gets the later take.
            const run = queue.then(async () => {
                const id = nextId++;

                try {
                    const samples = await samplesFromRecording(blob);
                    const target = listening();

                    return await new Promise<string>((resolve, reject) => {
                        const timeout = window.setTimeout(() => {
                            target.terminate();
                            if (worker === target) {
                                worker = null;
                            }
                            fail(
                                new TranscriptionError(
                                    'model',
                                    'Speech processing timed out. Please try again.',
                                ),
                            );
                        }, TRANSCRIPTION_TIMEOUT_MS);

                        waiters.set(id, {
                            onProgress,
                            resolve: (text) => {
                                window.clearTimeout(timeout);
                                resolve(text);
                            },
                            reject: (error) => {
                                window.clearTimeout(timeout);
                                reject(error);
                            },
                        });
                        try {
                            target.postMessage(transcribeCommand(id, samples));
                        } catch (error) {
                            waiters.get(id)?.reject(error);
                            waiters.delete(id);
                        }
                    });
                } catch (error) {
                    waiters.delete(id);

                    throw error instanceof TranscriptionError
                        ? error
                        : new TranscriptionError('model');
                }
            });

            // A failed answer must not block the next one.
            queue = run.catch(() => undefined);

            return run;
        },

        dispose: () => {
            if (worker !== null) {
                worker.terminate();
                worker = null;
            }

            fail(new TranscriptionError('cancelled'));
            closeListeningContext();
        },
    };
}
