import { flushPromises, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import AnswerComparison from '@/components/AnswerComparison.vue';
import {
    dropEphemeralTake,
    setRecorder,
    type RecordingAdapter,
    type RecordingHandlers,
} from '@/lib/recording';
import { setSpeech } from '@/lib/speech';
import type {
    SpeechHandlers,
    SpeechProvider,
    SpeechRequest,
    SpeechVoice,
} from '@/lib/speech';

vi.mock('vue-sonner', () => ({
    toast: { info: vi.fn(), error: vi.fn() },
}));

const ENGLISH_VOICE: SpeechVoice = {
    id: 'en-gb-standard',
    name: 'English (International)',
    lang: 'en-GB',
    local: true,
    default: true,
};

/** Stands in for the browser's speech synthesis. */
function fakeSpeech(
    options: { supported?: boolean; boundaries?: boolean } = {},
): SpeechProvider & {
    spoken: SpeechRequest[];
    handlers: SpeechHandlers[];
    stops: number;
} {
    const spoken: SpeechRequest[] = [];
    const handlers: SpeechHandlers[] = [];
    const state = { stops: 0 };
    const supported = options.supported ?? true;

    return {
        spoken,
        handlers,
        get stops() {
            return state.stops;
        },
        isSupported: () => supported,
        supportsWordBoundaries: () => options.boundaries ?? true,
        voices: () => (supported ? [ENGLISH_VOICE] : []),
        speak(request: SpeechRequest, nextHandlers: SpeechHandlers): void {
            spoken.push(request);
            handlers.push(nextHandlers);
        },
        pause: vi.fn(),
        resume: vi.fn(),
        stop(): void {
            state.stops += 1;
        },
        subscribe: () => () => {},
    };
}

/** Stands in for microphone capture, driven by the test. */
function fakeRecorder(
    options: {
        supported?: boolean;
        secure?: boolean;
        microphone?: boolean;
    } = {},
): RecordingAdapter & {
    starts: { limit: number; handlers: RecordingHandlers }[];
} {
    const starts: { limit: number; handlers: RecordingHandlers }[] = [];
    const state = { recording: false, paused: false };

    return {
        starts,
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
            starts.at(-1)?.handlers.onPaused?.();
        },
        resume(): void {
            if (!state.recording || !state.paused) {
                return;
            }

            state.paused = false;
            starts.at(-1)?.handlers.onResumed?.();
        },
        stop(): void {
            if (!state.recording) {
                return;
            }

            state.recording = false;
            state.paused = false;
            starts.at(-1)?.handlers.onStopped?.(new Blob(['take']));
        },
        discard(): void {
            state.recording = false;
            state.paused = false;
        },
        snapshot: () => (state.recording ? new Blob(['snapshot']) : null),
        permissionState: () => Promise.resolve('granted'),
    };
}

class FakeAudio {
    played = 0;
    paused = 0;
    onended: (() => void) | null = null;
    onpause: (() => void) | null = null;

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

function stubHighlightApi(): void {
    const registry = new Map<string, unknown>();

    class FakeHighlight {
        constructor(public range: Range) {}
    }

    Object.defineProperty(globalThis, 'Highlight', {
        configurable: true,
        writable: true,
        value: FakeHighlight,
    });

    Object.defineProperty(CSS, 'highlights', {
        configurable: true,
        value: {
            set: (name: string, value: unknown): void => {
                registry.set(name, value);
            },
            delete: (name: string): void => {
                registry.delete(name);
            },
        },
    });
}

function naturalHost(html = 'I would like soup, please.'): HTMLElement {
    const host = document.createElement('div');
    host.id = 'natural-answer';
    host.innerHTML = html;
    document.body.append(host);

    return host;
}

function mountComparison(
    props: Record<string, unknown> = {},
    html?: string,
): ReturnType<typeof mount> {
    const target = html === undefined ? naturalHost() : naturalHost(html);

    const wrapper = mount(AnswerComparison, {
        attachTo: document.body,
        props: {
            label: 'Record an answer to question 1',
            storageKey: 'answer-1',
            naturalAnswerTarget: () => target,
            ...props,
        },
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

function installRecorder(
    options: Parameters<typeof fakeRecorder>[0] = {},
): ReturnType<typeof fakeRecorder> {
    const recorder = fakeRecorder(options);
    setRecorder(recorder);

    return recorder;
}

/** Record, stop, and leave the take ready to play back. */
async function recordTake(
    wrapper: ReturnType<typeof mount>,
    recorder: ReturnType<typeof fakeRecorder>,
): Promise<void> {
    await labelled(wrapper, 'Record an answer to question 1').trigger('click');
    recorder.starts.at(-1)?.handlers.onStarted?.();
    await flushPromises();

    await labelled(
        wrapper,
        'Stop recording: Record an answer to question 1',
    ).trigger('click');
    await flushPromises();
}

beforeEach(() => {
    created = [];
    dropEphemeralTake('answer-1');
    stubHighlightApi();

    Object.defineProperty(window, 'Audio', {
        configurable: true,
        writable: true,
        value: function FakeAudioConstructor(): FakeAudio {
            const audio = new FakeAudio();
            created.push(audio);

            return audio;
        },
    });

    vi.spyOn(URL, 'createObjectURL').mockImplementation(
        () => 'blob:memory-take',
    );
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
    Range.prototype.getBoundingClientRect = () =>
        ({
            width: 0,
            height: 0,
            top: 0,
            right: 0,
            bottom: 0,
            left: 0,
            x: 0,
            y: 0,
            toJSON: () => ({}),
        }) as DOMRect;
});

afterEach(() => {
    for (const wrapper of wrappers) {
        try {
            wrapper.unmount();
        } catch {
            // Already unmounted inside the test on purpose.
        }
    }

    wrappers = [];
    setSpeech(null);
    setRecorder(null);
    document.body.innerHTML = '';
    vi.restoreAllMocks();
});

describe('comparing with the natural answer', () => {
    it('offers both sides under distinct labels', () => {
        installRecorder();
        setSpeech(fakeSpeech());

        const wrapper = mountComparison();

        expect(wrapper.text()).toContain('Your recording');
        expect(wrapper.text()).toContain('Natural answer');
        expect(exists(wrapper, 'Record an answer to question 1')).toBe(true);
        expect(exists(wrapper, 'Read the natural answer aloud')).toBe(true);
    });

    it('keeps only the recording when the answer has no natural version', () => {
        installRecorder();
        setSpeech(fakeSpeech());

        const wrapper = mountComparison({ naturalAnswerTarget: undefined });

        expect(wrapper.text()).not.toContain('Natural answer');
        expect(exists(wrapper, 'Record an answer to question 1')).toBe(true);
    });

    it('plays the natural answer even when nothing was recorded', async () => {
        installRecorder();
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountComparison();

        await labelled(wrapper, 'Read the natural answer aloud').trigger(
            'click',
        );

        expect(speech.spoken[0]?.text).toBe('I would like soup, please.');
    });

    it('speaks formatted text as plain words and leaves it untouched', async () => {
        installRecorder();
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountComparison(
            {},
            '<p>I would like <strong>soup</strong>, please.</p>',
        );
        const before = document.getElementById('natural-answer')?.innerHTML;

        await labelled(wrapper, 'Read the natural answer aloud').trigger(
            'click',
        );

        expect(speech.spoken[0]?.text).toBe('I would like soup, please.');
        expect(document.getElementById('natural-answer')?.innerHTML).toBe(
            before,
        );
    });

    it('stays silent on mount and never advances by itself', () => {
        installRecorder();
        const speech = fakeSpeech();
        setSpeech(speech);

        mountComparison();

        expect(speech.spoken).toHaveLength(0);
        expect(created).toHaveLength(0);
    });
});

describe('one side audible at a time', () => {
    it('stops the reading when the learner plays their recording', async () => {
        const recorder = installRecorder();
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountComparison();

        await recordTake(wrapper, recorder);

        await labelled(wrapper, 'Read the natural answer aloud').trigger(
            'click',
        );
        expect(speech.spoken).toHaveLength(1);

        await labelled(
            wrapper,
            'Play your recording: Record an answer to question 1',
        ).trigger('click');

        expect(speech.stops).toBeGreaterThanOrEqual(1);
        expect(created[0]?.played).toBe(1);
    });

    it('stops the recording when the natural answer starts', async () => {
        const recorder = installRecorder();
        setSpeech(fakeSpeech());
        const wrapper = mountComparison();

        await recordTake(wrapper, recorder);

        await labelled(
            wrapper,
            'Play your recording: Record an answer to question 1',
        ).trigger('click');
        expect(created[0]?.played).toBe(1);

        await labelled(wrapper, 'Read the natural answer aloud').trigger(
            'click',
        );

        expect(created[0]?.paused).toBe(1);
    });

    it('stops a reading when a new recording starts', async () => {
        const recorder = installRecorder();
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountComparison();

        await labelled(wrapper, 'Read the natural answer aloud').trigger(
            'click',
        );
        expect(speech.spoken).toHaveLength(1);

        await labelled(wrapper, 'Record an answer to question 1').trigger(
            'click',
        );
        recorder.starts.at(-1)?.handlers.onStarted?.();
        await flushPromises();

        expect(speech.stops).toBeGreaterThanOrEqual(1);
    });
});

describe('honest availability states', () => {
    it('still reads the natural answer without a microphone', async () => {
        installRecorder({ microphone: false });
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountComparison();

        await flushPromises();

        expect(wrapper.text()).toContain('No microphone was found');
        expect(wrapper.text()).toContain('Natural answer');
        expect(exists(wrapper, 'Read the natural answer aloud')).toBe(true);
    });

    it('still records when read-aloud is unavailable', () => {
        installRecorder();
        setSpeech(fakeSpeech({ supported: false }));
        const wrapper = mountComparison();

        expect(wrapper.text()).not.toContain('Natural answer');
        expect(exists(wrapper, 'Record an answer to question 1')).toBe(true);
    });

    it('never judges the attempt', () => {
        installRecorder();
        setSpeech(fakeSpeech());

        const wrapper = mountComparison();

        expect(wrapper.text()).not.toMatch(/correct|incorrect|rating/i);
    });
});

describe('comparison stays on the device', () => {
    it('makes no request through a full compare cycle', async () => {
        const recorder = installRecorder();
        setSpeech(fakeSpeech());
        const fetchSpy = vi
            .spyOn(globalThis, 'fetch')
            .mockResolvedValue(new Response());
        const openSpy = vi
            .spyOn(XMLHttpRequest.prototype, 'open')
            .mockImplementation(() => {});

        const wrapper = mountComparison();

        await recordTake(wrapper, recorder);
        await labelled(
            wrapper,
            'Play your recording: Record an answer to question 1',
        ).trigger('click');
        await labelled(wrapper, 'Read the natural answer aloud').trigger(
            'click',
        );

        expect(fetchSpy).not.toHaveBeenCalled();
        expect(openSpy).not.toHaveBeenCalled();
    });
});
