import { flushPromises, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import SpeechPlayButton from '@/components/SpeechPlayButton.vue';
import {
    resetVoicePreference,
    useVoicePreference,
} from '@/composables/useVoicePreference';
import { setSpeech } from '@/lib/speech';
import type {
    SpeechHandlers,
    SpeechProvider,
    SpeechRequest,
    SpeechVoice,
} from '@/lib/speech';

const infoToast = vi.fn();
const errorToast = vi.fn();

/** Every preference save the speed control sends. */
const preferencePatches: { url: string; data: unknown }[] = [];

vi.mock('vue-sonner', () => ({
    toast: {
        info: (...args: unknown[]) => infoToast(...args),
        error: (...args: unknown[]) => errorToast(...args),
    },
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: {
        patch: (url: string, data: unknown): void => {
            preferencePatches.push({ url, data });
        },
    },
}));

const ENGLISH_VOICE: SpeechVoice = {
    id: 'en-gb-standard',
    name: 'English (International)',
    lang: 'en-GB',
    local: true,
    default: true,
};

/** The highlight registry the app paints into, kept for assertions. */
const highlights = new Map<string, unknown>();

class FakeHighlight {
    constructor(public range: Range) {}
}

function stubHighlightApi(): void {
    Object.defineProperty(globalThis, 'Highlight', {
        configurable: true,
        writable: true,
        value: FakeHighlight,
    });

    Object.defineProperty(CSS, 'highlights', {
        configurable: true,
        value: {
            set: (name: string, highlight: unknown): void => {
                highlights.set(name, highlight);
            },
            delete: (name: string): void => {
                highlights.delete(name);
            },
        },
    });
}

/**
 * Stands in for the browser adapter. It records what it was asked to speak and
 * lets a test drive the provider events the browser would send.
 */
function fakeSpeech(options: { boundaries?: boolean } = {}): SpeechProvider & {
    spoken: SpeechRequest[];
    handlers: SpeechHandlers[];
    pauses: number;
    resumes: number;
    stops: number;
} {
    const spoken: SpeechRequest[] = [];
    const handlers: SpeechHandlers[] = [];
    const state = { pauses: 0, resumes: 0, stops: 0 };

    return {
        spoken,
        handlers,
        get pauses() {
            return state.pauses;
        },
        get resumes() {
            return state.resumes;
        },
        get stops() {
            return state.stops;
        },
        isSupported: () => true,
        supportsWordBoundaries: () => options.boundaries ?? true,
        voices: () => [ENGLISH_VOICE],
        speak(request: SpeechRequest, nextHandlers: SpeechHandlers): void {
            spoken.push(request);
            handlers.push(nextHandlers);
        },
        pause(): void {
            state.pauses += 1;
        },
        resume(): void {
            state.resumes += 1;
        },
        stop(): void {
            state.stops += 1;
        },
        subscribe: () => () => {},
    };
}

function mountButton(
    id: string,
    text: string,
    label = 'Read the answer aloud',
) {
    const host = document.createElement('div');
    host.id = `${id}-target`;
    host.textContent = text;
    document.body.append(host);

    return mount(SpeechPlayButton, {
        attachTo: document.body,
        props: {
            label,
            target: () => host,
        },
    });
}

function button(wrapper: ReturnType<typeof mountButton>) {
    return wrapper.get('button');
}

function labelled(wrapper: ReturnType<typeof mountButton>, label: string) {
    return wrapper.get(`button[aria-label="${label}"]`);
}

let mounted: ReturnType<typeof mountButton>[] = [];

function mountTarget(
    ...args: Parameters<typeof mountButton>
): ReturnType<typeof mountButton> {
    const wrapper = mountButton(...args);
    mounted.push(wrapper);

    return wrapper;
}

beforeEach(() => {
    highlights.clear();
    infoToast.mockClear();
    errorToast.mockClear();
    preferencePatches.length = 0;
    resetVoicePreference();
    stubHighlightApi();
    Element.prototype.scrollIntoView = vi.fn();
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
    for (const wrapper of mounted) {
        wrapper.unmount();
    }

    mounted = [];
    setSpeech(null);
    resetVoicePreference();
    document.body.innerHTML = '';
});

describe('playing saved text', () => {
    it('stays silent until the learner presses play', () => {
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountTarget(
            'answer',
            'I went to the market yesterday.',
        );

        expect(speech.spoken).toHaveLength(0);
        expect(highlights.size).toBe(0);
        expect(button(wrapper).attributes('aria-label')).toBe(
            'Read the answer aloud',
        );
    });

    it('speaks the visible text and can be stopped', async () => {
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountTarget(
            'answer',
            'I went to the market yesterday.',
        );

        await button(wrapper).trigger('click');

        expect(speech.spoken[0]?.text).toBe('I went to the market yesterday.');

        speech.handlers[0]?.onStart?.();
        await wrapper.vm.$nextTick();

        await labelled(wrapper, 'Stop reading: Read the answer aloud').trigger(
            'click',
        );

        expect(speech.stops).toBe(1);
        expect(button(wrapper).attributes('aria-label')).toBe(
            'Read the answer aloud',
        );
    });

    it('paints the word the voice has reached and clears it on stop', async () => {
        const speech = fakeSpeech({ boundaries: true });
        setSpeech(speech);
        const wrapper = mountTarget('answer', 'Hello there, friend.');

        await button(wrapper).trigger('click');
        speech.handlers[0]?.onBoundary?.({ charIndex: 0, charLength: 5 });
        await wrapper.vm.$nextTick();

        expect(highlights.has('speech-word')).toBe(true);

        await labelled(wrapper, 'Stop reading: Read the answer aloud').trigger(
            'click',
        );

        expect(highlights.has('speech-word')).toBe(false);
    });

    it('continues across parts and stops painting at the end', async () => {
        const speech = fakeSpeech({ boundaries: true });
        setSpeech(speech);
        const longText = `${'A fairly short sentence. '.repeat(12)}The end.`;
        const wrapper = mountTarget('answer', longText);

        await button(wrapper).trigger('click');

        expect(speech.spoken).toHaveLength(1);

        speech.handlers[0]?.onEnd?.();
        await wrapper.vm.$nextTick();

        expect(speech.spoken.length).toBeGreaterThan(1);
        expect(speech.spoken.map((part) => part.text).join(' ')).toContain(
            'The end.',
        );

        speech.handlers.at(-1)?.onEnd?.();
        await wrapper.vm.$nextTick();

        expect(highlights.has('speech-word')).toBe(false);
        expect(button(wrapper).attributes('aria-label')).toBe(
            'Read the answer aloud',
        );
    });

    it('says plainly when the voice cannot highlight words', async () => {
        const speech = fakeSpeech({ boundaries: false });
        setSpeech(speech);
        const wrapper = mountTarget('answer', 'Hello there.');

        await button(wrapper).trigger('click');
        speech.handlers[0]?.onStart?.();
        await wrapper.vm.$nextTick();

        expect(infoToast).toHaveBeenCalledWith(
            'Reading without synchronized word highlighting.',
        );
        expect(highlights.size).toBe(0);
    });

    it('pauses and resumes the same reading, keeping its highlight', async () => {
        const speech = fakeSpeech({ boundaries: true });
        setSpeech(speech);
        const wrapper = mountTarget('answer', 'Hello there, friend.');

        await button(wrapper).trigger('click');
        speech.handlers[0]?.onStart?.();
        speech.handlers[0]?.onBoundary?.({ charIndex: 0, charLength: 5 });
        await wrapper.vm.$nextTick();

        await labelled(wrapper, 'Pause reading: Read the answer aloud').trigger(
            'click',
        );

        expect(speech.pauses).toBe(1);
        expect(highlights.has('speech-word')).toBe(true);
        expect(
            wrapper
                .find(
                    'button[aria-label="Resume reading: Read the answer aloud"]',
                )
                .exists(),
        ).toBe(true);

        await labelled(
            wrapper,
            'Resume reading: Read the answer aloud',
        ).trigger('click');

        expect(speech.resumes).toBe(1);
        expect(speech.stops).toBe(0);
        expect(
            wrapper
                .find(
                    'button[aria-label="Pause reading: Read the answer aloud"]',
                )
                .exists(),
        ).toBe(true);
    });

    it('stops a paused reading and clears its highlight', async () => {
        const speech = fakeSpeech({ boundaries: true });
        setSpeech(speech);
        const wrapper = mountTarget('answer', 'Hello there, friend.');

        await button(wrapper).trigger('click');
        speech.handlers[0]?.onBoundary?.({ charIndex: 0, charLength: 5 });
        await wrapper.vm.$nextTick();

        await labelled(wrapper, 'Pause reading: Read the answer aloud').trigger(
            'click',
        );
        await labelled(wrapper, 'Stop reading: Read the answer aloud').trigger(
            'click',
        );

        expect(speech.stops).toBe(1);
        expect(highlights.has('speech-word')).toBe(false);
        expect(wrapper.findAll('button')).toHaveLength(2);
        expect(button(wrapper).attributes('aria-label')).toBe(
            'Read the answer aloud',
        );
    });

    it('stops a paused reading when another item starts', async () => {
        const speech = fakeSpeech();
        setSpeech(speech);
        const first = mountTarget('first', 'The first answer.');
        const second = mountTarget(
            'second',
            'The second answer.',
            'Read again',
        );

        await button(first).trigger('click');
        await labelled(first, 'Pause reading: Read the answer aloud').trigger(
            'click',
        );

        expect(speech.pauses).toBe(1);

        await button(second).trigger('click');

        expect(speech.stops).toBeGreaterThanOrEqual(1);
        expect(first.findAll('button')).toHaveLength(2);
        expect(button(first).attributes('aria-label')).toBe(
            'Read the answer aloud',
        );
    });

    it('keeps only the newest reading speaking', async () => {
        const speech = fakeSpeech();
        setSpeech(speech);
        const first = mountTarget('first', 'The first answer.');
        const second = mountTarget(
            'second',
            'The second answer.',
            'Read again',
        );

        await button(first).trigger('click');
        speech.handlers[0]?.onStart?.();
        await first.vm.$nextTick();

        await button(second).trigger('click');
        speech.handlers[1]?.onStart?.();
        await second.vm.$nextTick();

        expect(speech.stops).toBeGreaterThanOrEqual(1);
        expect(speech.spoken.map((part) => part.text)).toEqual([
            'The first answer.',
            'The second answer.',
        ]);
        expect(button(first).attributes('aria-label')).toBe(
            'Read the answer aloud',
        );
    });
});

describe('keeping focus on the control in hand', () => {
    it('moves focus to pause when play becomes pause, and back to play on stop', async () => {
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountTarget('answer', 'Hello there.');

        const play = button(wrapper);
        (play.element as HTMLElement).focus();
        await play.trigger('click');
        await flushPromises();

        const pause = labelled(wrapper, 'Pause reading: Read the answer aloud');
        expect(document.activeElement).toBe(pause.element);

        await labelled(wrapper, 'Stop reading: Read the answer aloud').trigger(
            'click',
        );
        await flushPromises();

        expect(document.activeElement).toBe(button(wrapper).element);
        expect(button(wrapper).attributes('aria-label')).toBe(
            'Read the answer aloud',
        );
    });

    it('returns focus to play when a reading ends on its own', async () => {
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountTarget('answer', 'Hello there.');

        await button(wrapper).trigger('click');
        (
            labelled(wrapper, 'Pause reading: Read the answer aloud')
                .element as HTMLElement
        ).focus();

        speech.handlers[0]?.onEnd?.();
        await flushPromises();

        expect(document.activeElement).toBe(button(wrapper).element);
    });
});

describe('choosing a reading speed beside the play button', () => {
    it('speaks at the shared speed preference', async () => {
        const speech = fakeSpeech();
        setSpeech(speech);
        useVoicePreference().sync({ voice_id: null, rate: 1.25 });
        const wrapper = mountTarget('answer', 'Hello there.');

        await button(wrapper).trigger('click');

        expect(speech.spoken[0]?.rate).toBe(1.25);
    });

    it('opens the speed popup without starting playback', async () => {
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountTarget('answer', 'Hello there.');

        await wrapper
            .get('button[aria-label="Reading speed: 1×"]')
            .trigger('click');
        await flushPromises();

        expect(speech.spoken).toHaveLength(0);
        expect(document.body.textContent).toContain('Reading speed');
        expect(document.body.textContent).toContain('0.75×');
        expect(document.body.textContent).toContain('1.25×');
    });

    it('updates the shared speed and shows it on the trigger', async () => {
        const speech = fakeSpeech();
        setSpeech(speech);
        const wrapper = mountTarget('answer', 'Hello there.');

        await wrapper
            .get('button[aria-label="Reading speed: 1×"]')
            .trigger('click');
        await flushPromises();

        const slower = [...document.querySelectorAll('button')].find(
            (candidate) => candidate.textContent?.trim() === '1.25×',
        );

        expect(slower).toBeDefined();
        slower?.click();
        await flushPromises();

        expect(preferencePatches).toHaveLength(1);
        expect(preferencePatches[0]?.data).toEqual({
            voice_id: null,
            rate: 1.25,
        });
        expect(
            wrapper.find('button[aria-label="Reading speed: 1.25×"]').exists(),
        ).toBe(true);
        expect(speech.spoken).toHaveLength(0);
    });
});
