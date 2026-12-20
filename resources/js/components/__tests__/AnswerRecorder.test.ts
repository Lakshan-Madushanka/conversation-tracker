import { flushPromises, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import AnswerRecorder from '@/components/AnswerRecorder.vue';
import {
    dropEphemeralTake,
    fetchEphemeralTake,
    setRecorder,
    type RecordingAdapter,
    type RecordingHandlers,
} from '@/lib/recording';
import {
    MODEL_DOWNLOAD_HINT_MB,
    setTranscriber,
    TranscriptionError,
    type TranscriptionFailure,
    type TranscriptionProgress,
} from '@/lib/stt';

/**
 * Stands in for the browser adapter. It records what it was asked to do and
 * lets a test drive the capture events the microphone would send.
 */
function fakeRecorder(
    options: {
        supported?: boolean;
        secure?: boolean;
        microphone?: boolean;
        permission?: PermissionState | 'unknown';
    } = {},
): RecordingAdapter & {
    starts: { limit: number; handlers: RecordingHandlers }[];
    stops: number;
    discards: number;
    pauses: number;
    resumes: number;
    last(): { limit: number; handlers: RecordingHandlers } | undefined;
} {
    const starts: { limit: number; handlers: RecordingHandlers }[] = [];
    const state = {
        stops: 0,
        discards: 0,
        pauses: 0,
        resumes: 0,
        recording: false,
        paused: false,
    };

    const adapter = {
        starts,
        stops: 0,
        discards: 0,
        pauses: 0,
        resumes: 0,
        isSupported: () => options.supported ?? true,
        isSecureContext: () => options.secure ?? true,
        hasMicrophone: () => options.microphone ?? true,
        isRecording: () => state.recording && !state.paused,
        isPaused: () => state.recording && state.paused,
        start(limit: number, handlers: RecordingHandlers): void {
            if (state.recording) {
                return;
            }

            state.recording = true;
            state.paused = false;
            starts.push({ limit, handlers });
        },
        pause(): void {
            if (!state.recording || state.paused) {
                return;
            }

            state.paused = true;
            state.pauses += 1;
            adapter.pauses = state.pauses;
            starts.at(-1)?.handlers.onPaused?.();
        },
        resume(): void {
            if (!state.recording || !state.paused) {
                return;
            }

            state.paused = false;
            state.resumes += 1;
            adapter.resumes = state.resumes;
            starts.at(-1)?.handlers.onResumed?.();
        },
        stop(): void {
            if (!state.recording) {
                return;
            }

            state.recording = false;
            state.paused = false;
            state.stops += 1;
            adapter.stops = state.stops;
            starts.at(-1)?.handlers.onStopped?.(new Blob(['take']));
        },
        discard(): void {
            if (!state.recording) {
                return;
            }

            state.recording = false;
            state.paused = false;
            state.discards += 1;
            adapter.discards = state.discards;
        },
        snapshot: () => (state.recording ? new Blob(['snapshot']) : null),
        permissionState: () => Promise.resolve(options.permission ?? 'prompt'),
        last: () => starts.at(-1),
    };

    return adapter;
}

class FakeAudio {
    played = 0;
    paused = 0;
    onended: (() => void) | null = null;
    onpause: (() => void) | null = null;
    src = '';

    constructor(src: string) {
        this.src = src;
    }

    play(): Promise<void> {
        this.played += 1;

        return Promise.resolve();
    }

    pause(): void {
        this.paused += 1;
        this.onpause?.();
    }
}

let created: FakeAudio[] = [];
let wrappers: ReturnType<typeof mount>[] = [];
let keys: string[] = [];
let revokes: ReturnType<typeof vi.spyOn>;

function mountRecorder(props: Record<string, unknown> = {}) {
    const wrapper = mount(AnswerRecorder, {
        attachTo: document.body,
        props: { label: 'Record an answer to question 1', ...props },
    });

    wrappers.push(wrapper);

    return wrapper;
}

function labelled(wrapper: ReturnType<typeof mount>, label: string) {
    return wrapper.get(`button[aria-label="${label}"]`);
}

function exists(wrapper: ReturnType<typeof mount>, label: string): boolean {
    return wrapper.find(`button[aria-label="${label}"]`).exists();
}

async function recordFullTake(
    wrapper: ReturnType<typeof mount>,
    recorder: ReturnType<typeof fakeRecorder>,
    label = 'Record an answer to question 1',
): Promise<void> {
    await labelled(wrapper, label).trigger('click');

    recorder.last()?.handlers.onStarted?.();
    await wrapper.vm.$nextTick();

    await labelled(wrapper, `Stop recording: ${label}`).trigger('click');
    await flushPromises();
}

beforeEach(async () => {
    created = [];

    for (const key of ['answer-a', 'answer-b', 'answer-uid-9']) {
        dropEphemeralTake(key);
    }

    Object.defineProperty(window, 'Audio', {
        configurable: true,
        writable: true,
        value: function FakeAudioConstructor(src: string): FakeAudio {
            const audio = new FakeAudio(src);
            created.push(audio);

            return audio;
        },
    });

    vi.spyOn(URL, 'createObjectURL').mockImplementation(
        () => 'blob:memory-take',
    );
    revokes = vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
});

afterEach(async () => {
    for (const wrapper of wrappers) {
        try {
            wrapper.unmount();
        } catch {
            // Already unmounted inside the test on purpose.
        }
    }

    wrappers = [];
    keys = [];
    setRecorder(null);
    document.body.innerHTML = '';
    vi.restoreAllMocks();
    await flushPromises();
});

describe('recording an answer', () => {
    it('stays silent on the microphone until the learner presses record', () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);

        const wrapper = mountRecorder();

        expect(recorder.starts).toHaveLength(0);
        expect(exists(wrapper, 'Record an answer to question 1')).toBe(true);
    });

    it('records, shows a live indicator with time left, and plays back', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const wrapper = mountRecorder();

        await labelled(wrapper, 'Record an answer to question 1').trigger(
            'click',
        );

        expect(wrapper.get('span.sr-only[aria-live="polite"]').text()).toBe(
            'Requesting microphone permission.',
        );

        recorder.last()?.handlers.onStarted?.();
        await flushPromises();

        expect(wrapper.text()).toContain('Recording');
        expect(wrapper.text()).toContain('2:00 left');
        expect(
            exists(wrapper, 'Stop recording: Record an answer to question 1'),
        ).toBe(true);
        expect(recorder.last()?.limit).toBe(120);

        recorder.last()?.handlers.onTick?.(45);
        await flushPromises();
        expect(wrapper.text()).toContain('1:15 left');

        await labelled(
            wrapper,
            'Stop recording: Record an answer to question 1',
        ).trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain(
            'Ready to play back or turn into words.',
        );

        await labelled(
            wrapper,
            'Play your recording: Record an answer to question 1',
        ).trigger('click');
        await flushPromises();

        expect(created).toHaveLength(1);
        expect(created[0]?.played).toBe(1);
        expect(
            exists(wrapper, 'Stop playback: Record an answer to question 1'),
        ).toBe(true);

        created[0]?.onended?.();
        await flushPromises();

        expect(
            exists(
                wrapper,
                'Play your recording: Record an answer to question 1',
            ),
        ).toBe(true);
    });

    it('says playback stopped, not recording stopped, when playback ends', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const wrapper = mountRecorder();

        await recordFullTake(wrapper, recorder);
        await labelled(
            wrapper,
            'Play your recording: Record an answer to question 1',
        ).trigger('click');
        await flushPromises();

        await labelled(
            wrapper,
            'Stop playback: Record an answer to question 1',
        ).trigger('click');
        await flushPromises();

        expect(wrapper.get('span.sr-only[aria-live="polite"]').text()).toBe(
            'Playback stopped.',
        );
    });

    it('keeps focus on the replacement control as the phase changes', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const wrapper = mountRecorder();

        const record = labelled(wrapper, 'Record an answer to question 1');
        (record.element as HTMLElement).focus();
        await record.trigger('click');

        recorder.last()?.handlers.onStarted?.();
        await flushPromises();

        const pause = labelled(
            wrapper,
            'Pause recording: Record an answer to question 1',
        );
        expect(document.activeElement).toBe(pause.element);

        const stop = labelled(
            wrapper,
            'Stop recording: Record an answer to question 1',
        );
        await stop.trigger('click');
        await flushPromises();

        expect(document.activeElement).toBe(
            labelled(
                wrapper,
                'Play your recording: Record an answer to question 1',
            ).element,
        );
    });

    it('shows the time limit as a visible countdown', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const wrapper = mountRecorder({ timeLimitSeconds: 30 });

        await labelled(wrapper, 'Record an answer to question 1').trigger(
            'click',
        );
        recorder.last()?.handlers.onStarted?.();
        await flushPromises();

        expect(wrapper.text()).toContain('0:30 left');
        expect(recorder.last()?.limit).toBe(30);
    });

    it('stops safely when the limit is reached', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const wrapper = mountRecorder({ timeLimitSeconds: 30 });

        await recordFullTake(wrapper, recorder);
        await labelled(
            wrapper,
            'Record again: Record an answer to question 1',
        ).trigger('click');
        // An existing take asks for a replace first.
        await labelled(
            wrapper,
            'Replace the existing recording and start a new one',
        ).trigger('click');
        recorder.last()?.handlers.onStarted?.();
        await wrapper.vm.$nextTick();

        recorder.last()?.handlers.onTick?.(30);
        recorder.last()?.handlers.onLimit?.();
        await wrapper.vm.$nextTick();

        expect(recorder.stops).toBe(2);
        expect(
            exists(
                wrapper,
                'Play your recording: Record an answer to question 1',
            ),
        ).toBe(true);
    });

    it('keeps the text answer working when permission is refused', async () => {
        const recorder = fakeRecorder({ permission: 'denied' });
        setRecorder(recorder);
        const wrapper = mountRecorder();

        await labelled(wrapper, 'Record an answer to question 1').trigger(
            'click',
        );
        recorder.last()?.handlers.onError?.('denied');
        await flushPromises();

        expect(wrapper.text()).toContain(
            'Allow the microphone in your browser settings',
        );
        expect(exists(wrapper, 'Record an answer to question 1')).toBe(true);
        expect(wrapper.find('[role="alert"], [aria-live]').exists()).toBe(true);
    });

    it('returns focus to record when permission is refused', async () => {
        const recorder = fakeRecorder({ permission: 'denied' });
        setRecorder(recorder);
        const wrapper = mountRecorder();

        const record = labelled(wrapper, 'Record an answer to question 1');
        (record.element as HTMLElement).focus();
        await record.trigger('click');

        // Disabling the "Requestingâ€¦" button drops focus to the page, as
        // Chrome does while the permission prompt is open.
        document.body.tabIndex = -1;
        document.body.focus();
        expect(document.activeElement).toBe(document.body);

        recorder.last()?.handlers.onError?.('denied');
        await flushPromises();

        expect(document.activeElement).toBe(
            labelled(wrapper, 'Record an answer to question 1').element,
        );
    });

    it('explains an insecure page and a missing microphone without a dead button', async () => {
        setRecorder(fakeRecorder({ secure: false }));

        const insecure = mountRecorder();
        await flushPromises();
        expect(insecure.text()).toContain('secure (HTTPS) address');
        expect(exists(insecure, 'Record an answer to question 1')).toBe(false);
        insecure.unmount();
        wrappers = wrappers.filter((open) => open !== insecure);

        setRecorder(fakeRecorder({ microphone: false }));

        const silent = mountRecorder();
        await flushPromises();
        expect(silent.text()).toContain('No microphone was found');
        expect(exists(silent, 'Record an answer to question 1')).toBe(false);
    });

    it('explains an unsupported browser plainly', async () => {
        setRecorder(fakeRecorder({ supported: false }));

        const wrapper = mountRecorder();
        await flushPromises();

        expect(wrapper.text()).toContain('This browser cannot record audio.');
        expect(exists(wrapper, 'Record an answer to question 1')).toBe(false);
    });
});

describe('keeping one take per answer', () => {
    it('asks before replacing and leaves the take untouched on cancel', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const wrapper = mountRecorder();

        await recordFullTake(wrapper, recorder);

        await labelled(
            wrapper,
            'Record again: Record an answer to question 1',
        ).trigger('click');

        expect(recorder.starts).toHaveLength(1);
        expect(
            exists(
                wrapper,
                'Replace the existing recording and start a new one',
            ),
        ).toBe(true);

        await labelled(wrapper, 'Keep the existing recording').trigger('click');

        expect(recorder.starts).toHaveLength(1);
        expect(
            exists(
                wrapper,
                'Play your recording: Record an answer to question 1',
            ),
        ).toBe(true);
    });

    it('discards the take and offers recording again', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const wrapper = mountRecorder();

        await recordFullTake(wrapper, recorder);

        await labelled(
            wrapper,
            'Discard recording: Record an answer to question 1',
        ).trigger('click');
        await wrapper.vm.$nextTick();

        expect(exists(wrapper, 'Record an answer to question 1')).toBe(true);
        expect(
            exists(
                wrapper,
                'Play your recording: Record an answer to question 1',
            ),
        ).toBe(false);
    });

    it('captures only one recording at a time', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const first = mountRecorder({ storageKey: 'answer-a' });
        keys.push('answer-a');
        const second = mountRecorder({
            label: 'Record an answer to question 2',
            storageKey: 'answer-b',
        });
        keys.push('answer-b');

        await labelled(first, 'Record an answer to question 1').trigger(
            'click',
        );
        await labelled(second, 'Record an answer to question 2').trigger(
            'click',
        );

        expect(recorder.starts).toHaveLength(1);
    });

    it('plays only one recording at a time', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const first = mountRecorder({ storageKey: 'answer-a' });
        keys.push('answer-a');
        const second = mountRecorder({
            label: 'Record an answer to question 2',
            storageKey: 'answer-b',
        });
        keys.push('answer-b');

        await recordFullTake(first, recorder);
        await recordFullTake(
            second,
            recorder,
            'Record an answer to question 2',
        );

        await labelled(
            first,
            'Play your recording: Record an answer to question 1',
        ).trigger('click');
        await labelled(
            second,
            'Play your recording: Record an answer to question 2',
        ).trigger('click');

        expect(created).toHaveLength(2);
        expect(created[0]?.paused).toBe(1);
        expect(created[1]?.played).toBe(1);
        // The browser released the first take's memory when the second began.
        expect(revokes).toHaveBeenCalled();
    });
});

describe('a take belongs to the visit only', () => {
    it('survives a step change and is dropped when the learner discards it', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        keys.push('answer-uid-9');

        const wrapper = mountRecorder({ storageKey: 'answer-uid-9' });
        await recordFullTake(wrapper, recorder);
        wrapper.unmount();

        expect(fetchEphemeralTake('answer-uid-9')).toBeInstanceOf(Blob);

        const reopened = mountRecorder({ storageKey: 'answer-uid-9' });
        expect(
            exists(
                reopened,
                'Play your recording: Record an answer to question 1',
            ),
        ).toBe(true);

        await labelled(
            reopened,
            'Discard recording: Record an answer to question 1',
        ).trigger('click');

        expect(fetchEphemeralTake('answer-uid-9')).toBeUndefined();
    });

    it('forgets a take with no key the moment its control leaves the page', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);

        const wrapper = mountRecorder();
        await recordFullTake(wrapper, recorder);

        expect(created).toHaveLength(0);
        expect(fetchEphemeralTake('')).toBeUndefined();

        wrapper.unmount();
        wrappers = wrappers.filter((open) => open !== wrapper);

        const reopened = mountRecorder();
        expect(
            exists(
                reopened,
                'Play your recording: Record an answer to question 1',
            ),
        ).toBe(false);
    });

    it('stops the microphone when the control leaves the page mid-recording', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);

        const wrapper = mountRecorder();
        await labelled(wrapper, 'Record an answer to question 1').trigger(
            'click',
        );
        recorder.last()?.handlers.onStarted?.();
        await flushPromises();

        wrapper.unmount();
        wrappers = wrappers.filter((open) => open !== wrapper);

        expect(recorder.stops).toBe(1);
        expect(recorder.isRecording()).toBe(false);
    });

    it('announces an interrupted recording as discarded, not saved', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const wrapper = mountRecorder();

        await labelled(wrapper, 'Record an answer to question 1').trigger(
            'click',
        );
        recorder.last()?.handlers.onStarted?.();
        await wrapper.vm.$nextTick();

        recorder.last()?.handlers.onInterrupted?.();
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain(
            'The recording was interrupted and nothing was kept.',
        );
        expect(
            exists(
                wrapper,
                'Play your recording: Record an answer to question 1',
            ),
        ).toBe(false);
        expect(exists(wrapper, 'Record an answer to question 1')).toBe(true);
    });
});

describe('recording stays on the device', () => {
    it('makes no request through the whole record, play, discard cycle', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const fetchSpy = vi
            .spyOn(globalThis, 'fetch')
            .mockResolvedValue(new Response());
        const openSpy = vi
            .spyOn(XMLHttpRequest.prototype, 'open')
            .mockImplementation(() => {});

        const wrapper = mountRecorder();

        await recordFullTake(wrapper, recorder);
        await labelled(
            wrapper,
            'Play your recording: Record an answer to question 1',
        ).trigger('click');
        await labelled(
            wrapper,
            'Stop playback: Record an answer to question 1',
        ).trigger('click');
        await labelled(
            wrapper,
            'Discard recording: Record an answer to question 1',
        ).trigger('click');

        expect(fetchSpy).not.toHaveBeenCalled();
        expect(openSpy).not.toHaveBeenCalled();
    });
});

describe('turning a take into words on the device', () => {
    /** Stands in for the Whisper adapter, and drives its progress callbacks. */
    function fakeTranscriber(
        options: {
            supported?: boolean;
            text?: string;
            fail?: TranscriptionFailure;
        } = {},
    ) {
        const calls: {
            blob: Blob;
            onProgress?: (p: TranscriptionProgress) => void;
        }[] = [];

        return {
            calls,
            isSupported: () => options.supported ?? true,
            transcribe(
                blob: Blob,
                onProgress?: (progress: TranscriptionProgress) => void,
            ): Promise<string> {
                calls.push({
                    blob,
                    ...(onProgress === undefined ? {} : { onProgress }),
                });

                if (options.fail !== undefined) {
                    return Promise.reject(new TranscriptionError(options.fail));
                }

                return Promise.resolve(options.text ?? 'I would like a soup.');
            },
            dispose(): void {},
        };
    }

    afterEach(() => {
        setTranscriber(null);
    });

    it('offers nothing to a learner the page has not put in AI Mode', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        setTranscriber(fakeTranscriber());
        const wrapper = mountRecorder();

        await recordFullTake(wrapper, recorder);
        await flushPromises();

        expect(exists(wrapper, 'Add these words to my answer')).toBe(false);
    });

    it('hands the words to the answer, without sending the audio anywhere', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        const transcriber = fakeTranscriber({ text: 'I would like a soup.' });
        setTranscriber(transcriber);
        const fetchSpy = vi
            .spyOn(globalThis, 'fetch')
            .mockResolvedValue(new Response());

        const wrapper = mountRecorder({ canTranscribe: true });
        await recordFullTake(wrapper, recorder);

        await labelled(wrapper, 'Add these words to my answer').trigger(
            'click',
        );
        await flushPromises();

        expect(wrapper.emitted('transcript')?.at(-1)).toEqual([
            'I would like a soup.',
        ]);
        expect(transcriber.calls).toHaveLength(1);
        expect(transcriber.calls[0]?.blob).toBeInstanceOf(Blob);
        expect(fetchSpy).not.toHaveBeenCalled();
    });

    it('says what the wait is for, and keeps the take while it runs', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        let progress: ((p: TranscriptionProgress) => void) | undefined;
        setTranscriber({
            isSupported: () => true,
            transcribe: (_blob, onProgress) => {
                progress = onProgress;

                return new Promise(() => {});
            },
            dispose: (): void => {},
        });

        const wrapper = mountRecorder({ canTranscribe: true });
        await recordFullTake(wrapper, recorder);

        await labelled(wrapper, 'Add these words to my answer').trigger(
            'click',
        );
        await flushPromises();

        progress?.({ stage: 'loading', ratio: 0.2 });
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain('Downloading the speech model');
        expect(wrapper.text()).toContain(`${MODEL_DOWNLOAD_HINT_MB} MB`);
        expect(
            exists(
                wrapper,
                'Play your recording: Record an answer to question 1',
            ),
        ).toBe(true);

        progress?.({ stage: 'transcribing', ratio: null });
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain('Turning your words into text');
    });

    it('keeps the recording and explains a model that will not load', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        setTranscriber(fakeTranscriber({ fail: 'model' }));

        const wrapper = mountRecorder({ canTranscribe: true });
        await recordFullTake(wrapper, recorder);

        await labelled(wrapper, 'Add these words to my answer').trigger(
            'click',
        );
        await flushPromises();

        expect(wrapper.text()).toContain('speech model could not load');
        expect(wrapper.emitted('transcript')).toBeUndefined();
        expect(
            exists(
                wrapper,
                'Play your recording: Record an answer to question 1',
            ),
        ).toBe(true);
        expect(exists(wrapper, 'Add these words to my answer')).toBe(true);
    });

    it('explains a device that cannot run the model at all', async () => {
        const recorder = fakeRecorder();
        setRecorder(recorder);
        setTranscriber(fakeTranscriber({ supported: false }));

        const wrapper = mountRecorder({ canTranscribe: true });
        await recordFullTake(wrapper, recorder);

        await labelled(wrapper, 'Add these words to my answer').trigger(
            'click',
        );
        await flushPromises();

        expect(wrapper.text()).toContain(
            'cannot turn spoken answers into words',
        );
        expect(wrapper.emitted('transcript')).toBeUndefined();
    });
});

it('pauses and resumes recording without losing the take', async () => {
    const recorder = fakeRecorder();
    setRecorder(recorder);
    const wrapper = mountRecorder();

    await labelled(wrapper, 'Record an answer to question 1').trigger('click');
    recorder.last()?.handlers.onStarted?.();
    await flushPromises();

    labelled(wrapper, 'Stop recording: Record an answer to question 1'); // exists
    await labelled(
        wrapper,
        'Pause recording: Record an answer to question 1',
    ).trigger('click');
    await flushPromises();

    expect(recorder.pauses).toBe(1);
    expect(wrapper.text()).toContain('Paused');
    expect(
        exists(wrapper, 'Resume recording: Record an answer to question 1'),
    ).toBe(true);

    await labelled(
        wrapper,
        'Resume recording: Record an answer to question 1',
    ).trigger('click');
    await flushPromises();

    expect(recorder.resumes).toBe(1);
    expect(wrapper.text()).toContain('Recording');

    await labelled(
        wrapper,
        'Stop recording: Record an answer to question 1',
    ).trigger('click');
    await flushPromises();

    expect(
        exists(wrapper, 'Play your recording: Record an answer to question 1'),
    ).toBe(true);
});
