import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import AvatarNarrator from '@/components/AvatarNarrator.vue';
import { setSpeech } from '@/lib/speech';
import type {
    SpeechHandlers,
    SpeechProvider,
    SpeechRequest,
    SpeechVoice,
} from '@/lib/speech';

/**
 * What the avatar surface owes the learner before any 3D model is fetched.
 *
 * The reading only starts from the learner's own press, the words light in step with
 * whatever timing source this browser actually offers, and a device that cannot speak
 * or cannot draw WebGL still gets the sentence. These tests never reach TalkingHead:
 * the fake provider below is the seam, and the avatar only loads on a device with WebGL.
 */

const QUESTION = 'What did you order at the café?';

const VOICE: SpeechVoice = {
    id: 'en-gb',
    name: 'English (UK)',
    lang: 'en-GB',
    local: true,
    default: true,
};

function fakeSpeech(boundaries: boolean, supported = true) {
    const spoken: SpeechRequest[] = [];
    const handlers: SpeechHandlers[] = [];
    const stops: number[] = [];

    const provider: SpeechProvider & {
        spoken: SpeechRequest[];
        handlers: SpeechHandlers[];
        stops: number[];
    } = {
        spoken,
        handlers,
        stops,
        isSupported: () => supported,
        supportsWordBoundaries: () => boundaries,
        voices: () => [VOICE],
        speak(request, next) {
            spoken.push(request);
            handlers.push(next);
        },
        pause(): void {},
        resume(): void {},
        stop(): void {
            stops.push(1);
        },
        subscribe: () => () => {},
    };

    return provider;
}

let mounted: VueWrapper | undefined;

function render(): VueWrapper {
    mounted = mount(AvatarNarrator, {
        attachTo: document.body,
        props: { text: QUESTION, label: 'the tutor’s question' },
    });

    return mounted;
}

function playButton(): HTMLButtonElement | undefined {
    return (
        document.querySelector<HTMLButtonElement>(
            '[data-narrator-control="play"]',
        ) ?? undefined
    );
}

function pressPlay(): void {
    playButton()?.click();
}

/** The word the learner is hearing right now, if any. */
function litWord(): string | null {
    return (
        document.querySelector('[aria-current="true"]')?.textContent?.trim() ??
        null
    );
}

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
    setSpeech(null);
    vi.useRealTimers();
});

describe('nothing starts on its own', () => {
    it('shows the sentence and waits for a press', () => {
        const speech = fakeSpeech(true);
        setSpeech(speech);
        render();

        expect(document.body.textContent).toContain(QUESTION);
        expect(speech.spoken).toHaveLength(0);
    });

    it('speaks the whole sentence when the learner asks to hear it', async () => {
        const speech = fakeSpeech(true);
        setSpeech(speech);
        render();

        pressPlay();
        await vi.runOnlyPendingTimersAsync();

        expect(speech.spoken[0]).toMatchObject({
            text: QUESTION,
            voice: VOICE,
        });
    });
});

describe('the highlight follows whatever timing this browser gives', () => {
    it('lights the word a boundary points at', async () => {
        const speech = fakeSpeech(true);
        setSpeech(speech);
        render();

        pressPlay();
        await flushPromises();

        speech.handlers[0]?.onStart?.();
        speech.handlers[0]?.onBoundary?.({
            charIndex: QUESTION.indexOf('order'),
            charLength: 5,
        });
        await flushPromises();

        expect(litWord()).toBe('order');
    });

    it('falls back to the estimate when boundaries are advertised but never arrive', async () => {
        const speech = fakeSpeech(true);
        setSpeech(speech);
        render();

        pressPlay();
        await flushPromises();

        speech.handlers[0]?.onStart?.();
        await flushPromises();

        expect(litWord()).toBeNull();

        // The grace period is over, so the estimated timing lights wherever
        // the sentence has reached rather than starting the highlight again.
        vi.advanceTimersByTime(700);
        await flushPromises();

        const words = QUESTION.split(' ');
        const lit = litWord();

        expect(lit).not.toBeNull();
        expect(words).toContain(lit);
    });

    it('keeps lighting words on the estimate when the browser has no boundaries at all', async () => {
        const speech = fakeSpeech(false);
        setSpeech(speech);
        render();

        pressPlay();
        await flushPromises();

        speech.handlers[0]?.onStart?.();
        await flushPromises();

        expect(litWord()).toBe('What');

        vi.advanceTimersByTime(4000);
        await flushPromises();

        expect(litWord()).not.toBe('What');
    });
});

describe('a device that cannot speak or cannot draw', () => {
    it('still shows the sentence and says why there is no voice', async () => {
        setSpeech({
            isSupported: () => false,
            supportsWordBoundaries: () => false,
            voices: () => [],
            speak: (): void => {},
            pause: (): void => {},
            resume: (): void => {},
            stop: (): void => {},
            subscribe: () => () => {},
        });
        render();

        expect(document.body.textContent).toContain(QUESTION);
        expect(playButton()).toBeUndefined();
        expect(document.body.textContent).toContain(
            'This browser cannot read text aloud.',
        );
    });

    it('says the avatar is unavailable rather than leaving a blank box', async () => {
        const speech = fakeSpeech(true);
        setSpeech(speech);
        render();
        await flushPromises();

        pressPlay();
        await flushPromises();

        expect(document.body.textContent).toContain(
            'This browser cannot draw the 3D avatar.',
        );
    });
});

describe('leaving the question', () => {
    it('stops a reading still in progress', async () => {
        const speech = fakeSpeech(true);
        setSpeech(speech);
        const wrapper = render();

        pressPlay();
        await flushPromises();
        speech.handlers[0]?.onStart?.();

        wrapper.unmount();
        mounted = undefined;

        expect(speech.stops).toHaveLength(1);
    });

    it('stops the reading when the sentence it was saying is replaced', async () => {
        const speech = fakeSpeech(true);
        setSpeech(speech);
        const wrapper = render();

        pressPlay();
        await flushPromises();
        speech.handlers[0]?.onStart?.();

        await wrapper.setProps({ text: 'A different question entirely.' });

        expect(speech.stops).toHaveLength(1);
        expect(wrapper.text()).toContain('A different question entirely.');
    });
});
