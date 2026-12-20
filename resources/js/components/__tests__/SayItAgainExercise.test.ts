import { flushPromises, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import SayItAgainExercise from '@/components/review/SayItAgainExercise.vue';
import {
    clearEphemeralTakes,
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
import type { ReviewRating, SayItAgainCard } from '@/types';

vi.mock('vue-sonner', () => ({
    toast: { info: vi.fn(), error: vi.fn() },
}));

class FakeAudio {
    onended: (() => void) | null = null;
    onpause: (() => void) | null = null;

    play(): Promise<void> {
        return Promise.resolve();
    }

    pause(): void {
        this.onpause?.();
    }
}

beforeAll(() => {
    // jsdom leaves scrolling out; the browser scrolls for real.
    Element.prototype.scrollIntoView = vi.fn();
});

const ENGLISH_VOICE: SpeechVoice = {
    id: 'en-gb-standard',
    name: 'English (International)',
    lang: 'en-GB',
    local: true,
    default: true,
};

function fakeSpeech(
    options: { supported?: boolean; boundaries?: boolean } = {},
): SpeechProvider & {
    spoken: SpeechRequest[];
    stops: number;
} {
    const spoken: SpeechRequest[] = [];
    const state = { stops: 0 };
    const supported = options.supported ?? true;

    return {
        spoken,
        get stops() {
            return state.stops;
        },
        isSupported: () => supported,
        supportsWordBoundaries: () => options.boundaries ?? true,
        voices: () => (supported ? [ENGLISH_VOICE] : []),
        speak(request: SpeechRequest, _handlers: SpeechHandlers): void {
            spoken.push(request);
        },
        pause: vi.fn(),
        resume: vi.fn(),
        stop(): void {
            state.stops += 1;
        },
        subscribe: () => () => {},
    };
}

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

function card(overrides: Partial<SayItAgainCard> = {}): SayItAgainCard {
    return {
        kind: 'question',
        exercise: 'say_it_again',
        item_identity: '42',
        label: 'Say it again',
        question_html: '<p>Why did <strong>he</strong> leave early?</p>',
        question_text: 'Why did he leave early?',
        natural_html: '<p>What made him leave so early?</p>',
        natural_text: 'What made him leave so early?',
        source_kind: 'session',
        session_url: '/sessions/7?question=2&field=question',
        ...overrides,
    };
}

function mountExercise(props: Partial<{ rating: ReviewRating | null }> = {}) {
    return mount(SayItAgainExercise, {
        attachTo: document.body,
        props: {
            card: card(),
            rating: null,
            processing: false,
            undoOffered: false,
            undoProcessing: false,
            ...props,
        },
    });
}

function showButton(wrapper: ReturnType<typeof mountExercise>) {
    return wrapper
        .findAll('button')
        .find((button) => button.text().includes('Show natural answer'));
}

function labelled(wrapper: ReturnType<typeof mountExercise>, label: string) {
    return wrapper.get(`button[aria-label="${label}"]`);
}

beforeEach(() => {
    clearEphemeralTakes();
    setSpeech(fakeSpeech());
    setRecorder(fakeRecorder());

    Object.defineProperty(window, 'Audio', {
        configurable: true,
        writable: true,
        value: function FakeAudioConstructor(): FakeAudio {
            return new FakeAudio();
        },
    });

    vi.spyOn(URL, 'createObjectURL').mockImplementation(
        () => 'blob:memory-take',
    );
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
});

afterEach(() => {
    clearEphemeralTakes();
    setSpeech(null);
    setRecorder(null);
    document.body.innerHTML = '';
    vi.restoreAllMocks();
});

describe('opening the card', () => {
    it("shows the tutor's question with its formatting", () => {
        const wrapper = mountExercise();
        const question = wrapper.get('[role="group"]');

        expect(question.text()).toContain('Tutor’s question');
        expect(question.find('strong').text()).toBe('he');

        wrapper.unmount();
    });

    it('focuses the question so it is read first', async () => {
        const wrapper = mountExercise();
        await wrapper.vm.$nextTick();

        expect(document.activeElement).toBe(
            wrapper.get('[role="group"]').element,
        );

        wrapper.unmount();
    });

    it('hides the natural answer and the ratings until revealed', () => {
        const wrapper = mountExercise();

        expect(wrapper.text()).not.toContain('What made him leave');
        expect(
            wrapper
                .findAll('button')
                .filter((button) =>
                    ['Hard', 'Okay', 'Easy'].includes(button.text()),
                ),
        ).toHaveLength(0);
        expect(wrapper.text()).not.toContain('Your recording');

        wrapper.unmount();
    });

    it('does not ask to rate before the answer is shown', () => {
        const wrapper = mountExercise();

        expect(wrapper.emitted('ready')).toEqual([[false]]);

        wrapper.unmount();
    });
});

describe('showing the natural answer', () => {
    it('reveals the natural version in place', async () => {
        const wrapper = mountExercise();

        await showButton(wrapper)!.trigger('click');

        expect(wrapper.text()).toContain('Natural answer');
        expect(wrapper.get('h2').text()).toBe('Natural answer');
        expect(wrapper.html()).toContain('What made him leave so early?');

        wrapper.unmount();
    });

    it('moves focus to the natural answer and announces it calmly', async () => {
        const wrapper = mountExercise();

        await showButton(wrapper)!.trigger('click');
        await wrapper.vm.$nextTick();

        expect(document.activeElement).toBe(wrapper.get('h2').element);
        expect(wrapper.text()).toContain('Natural answer shown.');

        wrapper.unmount();
    });

    it('allows rating once the answer is shown', async () => {
        const wrapper = mountExercise();

        await showButton(wrapper)!.trigger('click');

        expect(wrapper.emitted('ready')?.at(-1)).toEqual([true]);
        expect(
            wrapper
                .findAll('button')
                .filter((button) =>
                    ['Hard', 'Okay', 'Easy'].includes(button.text()),
                ),
        ).toHaveLength(3);

        wrapper.unmount();
    });

    it('reveals from the keyboard when the card has focus', async () => {
        const wrapper = mountExercise();
        await wrapper.vm.$nextTick();

        document.body.dispatchEvent(
            new KeyboardEvent('keydown', { key: ' ', bubbles: true }),
        );
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain('Natural answer');

        wrapper.unmount();
    });
});

describe('voice in say it again', () => {
    it('offers recording and natural-answer playback after reveal', async () => {
        const wrapper = mountExercise();

        await showButton(wrapper)!.trigger('click');

        expect(wrapper.text()).toContain('Your recording');
        expect(wrapper.text()).toContain('Natural answer');
        expect(
            wrapper
                .find(
                    'button[aria-label="Record your answer for this question"]',
                )
                .exists(),
        ).toBe(true);
        expect(
            wrapper
                .find('button[aria-label="Read the natural answer aloud"]')
                .exists(),
        ).toBe(true);

        wrapper.unmount();
    });

    it('can record, replay, and hear the natural answer before rating', async () => {
        const recorder = fakeRecorder();
        const speech = fakeSpeech();
        setRecorder(recorder);
        setSpeech(speech);

        const wrapper = mountExercise();
        await showButton(wrapper)!.trigger('click');

        await labelled(wrapper, 'Record your answer for this question').trigger(
            'click',
        );
        recorder.starts.at(-1)?.handlers.onStarted?.();
        await flushPromises();
        await labelled(
            wrapper,
            'Stop recording: Record your answer for this question',
        ).trigger('click');
        await flushPromises();

        await labelled(
            wrapper,
            'Play your recording: Record your answer for this question',
        ).trigger('click');
        await labelled(wrapper, 'Read the natural answer aloud').trigger(
            'click',
        );

        expect(recorder.starts).toHaveLength(1);
        expect(speech.spoken[0]?.text).toBe('What made him leave so early?');

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Okay')!
            .trigger('click');

        expect(wrapper.emitted('rate')).toEqual([['okay']]);
        expect(wrapper.text()).not.toMatch(/correct|incorrect/i);

        wrapper.unmount();
    });

    it('keeps text-only rating working when recording is unavailable', async () => {
        setRecorder(
            fakeRecorder({
                supported: false,
                secure: false,
                microphone: false,
            }),
        );

        const wrapper = mountExercise();
        await showButton(wrapper)!.trigger('click');

        expect(wrapper.text()).not.toContain('Record');
        expect(
            wrapper
                .find('button[aria-label="Read the natural answer aloud"]')
                .exists(),
        ).toBe(true);

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Hard')!
            .trigger('click');

        expect(wrapper.emitted('rate')).toEqual([['hard']]);

        wrapper.unmount();
    });

    it('never records or plays before the learner acts', () => {
        const recorder = fakeRecorder();
        const speech = fakeSpeech();
        setRecorder(recorder);
        setSpeech(speech);

        const wrapper = mountExercise();

        expect(recorder.starts).toHaveLength(0);
        expect(speech.spoken).toHaveLength(0);

        wrapper.unmount();
    });
});

describe('rating and the original session', () => {
    it('reports the rating the learner picks', async () => {
        const wrapper = mountExercise();

        await showButton(wrapper)!.trigger('click');
        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Okay')!
            .trigger('click');

        expect(wrapper.emitted('rate')).toEqual([['okay']]);

        wrapper.unmount();
    });

    it('opens the original session in a new tab with a spoken note', async () => {
        const wrapper = mountExercise();

        await showButton(wrapper)!.trigger('click');

        const link = wrapper.get('a');

        expect(link.attributes('href')).toBe(
            '/sessions/7?question=2&field=question',
        );
        expect(link.attributes('target')).toBe('_blank');
        expect(link.attributes('rel')).toContain('noopener');
        expect(link.text()).toContain('Open original session');
        expect(link.text()).toContain('(opens in a new tab)');

        wrapper.unmount();
    });
});

describe('an already-rated card', () => {
    it('opens with the natural answer showing', () => {
        const wrapper = mountExercise({ rating: 'hard' });

        expect(wrapper.text()).toContain('What made him leave so early?');
        expect(wrapper.text()).toContain('Rated Hard');

        wrapper.unmount();
    });
});
