import { nextTick } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import AnswerRecorder from '@/components/AnswerRecorder.vue';
import RolePlayPanel from '@/components/RolePlayPanel.vue';
import { AiModeError, nextRolePlayQuestion } from '@/lib/ai-mode';
import { setRecorder } from '@/lib/recording';
import { setSpeech, type SpeechHandlers } from '@/lib/speech';
import type { AiModeConfig } from '@/types';

/**
 * The role-play turn, from the learner's side.
 *
 * What the editor is allowed to offer was decided by the server and arrives with the
 * page; these tests hold the panel to that, and to the two promises the turn makes: the
 * question the tutor wrote becomes a question card the learner keeps, and the words are
 * read aloud because asking for them is what the learner just did.
 */

const asked = vi.mocked(nextRolePlayQuestion);

vi.mock('@/lib/ai-mode', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/ai-mode')>()),
    nextRolePlayQuestion: vi.fn(),
}));

function config(overrides: Partial<AiModeConfig> = {}): AiModeConfig {
    return {
        blocker: null,
        features: {
            topic_suggestion: { ready: true, reason: null },
            role_play_question: { ready: true, reason: null },
            feedback_autofill: { ready: true, reason: null },
        },
        plans_url: 'http://localhost/plans',
        ...overrides,
    };
}

let mounted: VueWrapper | undefined;

function render(
    ai: AiModeConfig | undefined,
    options: {
        topic?: string;
        asked?: string[];
        answer?: string;
        canTranscribe?: boolean;
    } = {},
): VueWrapper {
    mounted = mount(RolePlayPanel, {
        attachTo: document.body,
        props: {
            ai,
            topic: options.topic ?? 'cafés',
            asked: options.asked ?? [],
            answer: options.answer ?? '',
            canTranscribe: options.canTranscribe ?? false,
        },
    });

    return mounted;
}

function askButton(): HTMLButtonElement | undefined {
    return (
        document.querySelector<HTMLButtonElement>('[data-role-play-ask]') ??
        undefined
    );
}

async function pressAsk(): Promise<void> {
    askButton()?.click();
    await flushPromises();
    // The answer arrives in a microtask and the panel re-renders in the next frame.
    await new Promise((resolve) => setTimeout(resolve));
    await flushPromises();
}

function spokenText(): string | null {
    const request = spoken.at(-1);

    return request === undefined ? null : request.text;
}

const spoken: { text: string }[] = [];
const speechHandlers: SpeechHandlers[] = [];

function fakeSpeech(): void {
    setSpeech({
        isSupported: () => true,
        supportsWordBoundaries: () => true,
        voices: () => [
            {
                id: 'en-gb',
                name: 'English (UK)',
                lang: 'en-GB',
                local: true,
                default: true,
            },
        ],
        speak: (request, handlers): void => {
            spoken.push({ text: request.text });
            speechHandlers.push(handlers);
        },
        pause: (): void => {},
        resume: (): void => {},
        stop: (): void => {},
        subscribe: () => () => {},
    });
}

function fakeRecorder(): void {
    setRecorder({
        isSupported: () => true,
        isSecureContext: () => true,
        hasMicrophone: () => true,
        isRecording: () => false,
        isPaused: () => false,
        start: (): void => {},
        pause: (): void => {},
        resume: (): void => {},
        stop: (): void => {},
        discard: (): void => {},
        snapshot: () => null,
        permissionState: () => Promise.resolve('granted'),
    });
}

function answerBox(): HTMLTextAreaElement | null {
    return document.querySelector<HTMLTextAreaElement>(
        '[data-role-play-answer]',
    );
}

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
    setSpeech(null);
    setRecorder(null);
    asked.mockReset();
    spoken.length = 0;
    speechHandlers.length = 0;
});

describe('what the panel offers', () => {
    it('shows nothing when the page carries no AI readiness at all', () => {
        render(undefined);

        expect(document.body.textContent ?? '').toBe('');
    });

    it('shows nothing to a learner whose Premium has ended', () => {
        render({ ...config(), blocker: 'premium_required' });

        expect(askButton()).toBeUndefined();
        expect(document.body.textContent ?? '').toBe('');
    });

    it('shows a disabled option until the admin configures the feature', async () => {
        render(
            config({
                features: {
                    role_play_question: {
                        ready: false,
                        reason: 'not_configured',
                    },
                },
            }),
        );

        expect(askButton()?.disabled).toBe(true);
        expect(document.body.textContent).toContain(
            'Ask an administrator to configure this AI feature.',
        );

        await pressAsk();

        expect(asked).not.toHaveBeenCalled();
    });

    it('sends a learner out of credits to the plans instead of a dead button', () => {
        render(
            config({
                blocker: 'credits_exhausted',
                features: {
                    role_play_question: {
                        ready: false,
                        reason: 'credits_exhausted',
                    },
                },
            }),
        );

        expect(askButton()).toBeUndefined();
        expect(document.querySelector('a')?.getAttribute('href')).toBe(
            'http://localhost/plans',
        );
    });

    it('waits for a topic, because a question from nothing is hard to read back', () => {
        render(config(), { topic: '  ' });

        expect(askButton()?.disabled).toBe(true);
        expect(document.body.textContent).toContain('Add a topic first');
    });
});

describe('the question the tutor wrote', () => {
    it('carries the topic and the questions already asked', async () => {
        asked.mockResolvedValue({
            role: 'a barista',
            question: 'What did you order?',
            credits_used: '6',
            balance: '240.00000000',
        });
        fakeSpeech();

        render(config(), { asked: ['How are you?'] });
        await pressAsk();

        expect(asked).toHaveBeenCalledWith('cafés', ['How are you?']);
    });

    it('hands the words to a question card and says who is asking', async () => {
        asked.mockResolvedValue({
            role: 'a barista',
            question: 'What did you order?',
            credits_used: '6',
            balance: '240.00000000',
        });
        fakeSpeech();

        const wrapper = render(config());
        await pressAsk();

        expect(wrapper.emitted('question')?.at(-1)).toEqual([
            'What did you order?',
        ]);
        expect(document.body.textContent).toContain('talking with a barista');
        expect(document.body.textContent).toContain('6 credits used');
        expect(document.body.textContent).toContain('240.00000000 left');
    });

    it('reads the question aloud, which is what asking for it means', async () => {
        asked.mockResolvedValue({
            role: 'a barista',
            question: 'What did you order?',
            credits_used: '6',
            balance: '240.00000000',
        });
        fakeSpeech();

        render(config());
        await pressAsk();

        expect(spokenText()).toBe('What did you order?');
    });

    it('asks again from the same panel, without losing the last question', async () => {
        asked
            .mockResolvedValueOnce({
                role: 'a barista',
                question: 'What did you order?',
                credits_used: '6',
                balance: '240.00000000',
            })
            .mockResolvedValueOnce({
                role: 'a barista',
                question: 'Was that your first coffee here?',
                credits_used: '6',
                balance: '234.00000000',
            });
        fakeSpeech();

        const wrapper = render(config());
        await pressAsk();
        await pressAsk();

        expect(asked).toHaveBeenCalledTimes(2);
        expect(wrapper.emitted('question')).toHaveLength(2);
        expect(document.body.textContent).toContain(
            'Was that your first coffee here?',
        );
    });
});

describe('a call that did not answer', () => {
    it('shows the server’s own sentence rather than an empty stage', async () => {
        asked.mockRejectedValue(
            new AiModeError(
                'unusable_answer',
                'AI Mode did not say anything useful this time.',
            ),
        );
        fakeSpeech();

        render(config());
        await pressAsk();

        expect(document.body.textContent).toContain(
            'AI Mode did not say anything useful this time.',
        );
        expect(document.querySelector('[aria-current="true"]')).toBeNull();
        expect(spokenText()).toBeNull();
    });

    it('points an exhausted learner at the plans', async () => {
        asked.mockRejectedValue(
            new AiModeError(
                'credits_exhausted',
                'You are out of AI credits.',
                'http://localhost/plans',
            ),
        );
        fakeSpeech();

        render(config());
        await pressAsk();

        expect(document.body.textContent).toContain(
            'You are out of AI credits.',
        );

        const link = [...document.querySelectorAll('a')].find((anchor) =>
            (anchor.textContent ?? '').includes('See plans'),
        );

        expect(link?.getAttribute('href')).toBe('http://localhost/plans');
    });
});

describe('answering inside the modal', () => {
    it('offers the same record control beside the answer', async () => {
        asked.mockResolvedValue({
            role: 'a barista',
            question: 'What did you order?',
            credits_used: '6',
            balance: '240.00000000',
        });
        fakeSpeech();
        fakeRecorder();

        const wrapper = render(config(), { canTranscribe: true });
        await pressAsk();

        expect(
            document.querySelector('[data-recorder-control="record"]'),
        ).not.toBeNull();
        expect(
            wrapper.findComponent(AnswerRecorder).props('canTranscribe'),
        ).toBe(true);
    });

    it('keeps the spoken words beside what was already typed', async () => {
        asked.mockResolvedValue({
            role: 'a barista',
            question: 'What did you order?',
            credits_used: '6',
            balance: '240.00000000',
        });
        fakeSpeech();
        fakeRecorder();

        const wrapper = render(config(), {
            answer: 'I went to the market.',
            canTranscribe: true,
        });
        await pressAsk();

        wrapper
            .findComponent(AnswerRecorder)
            .vm.$emit('transcript', 'They had no lemons.');
        await nextTick();

        expect(wrapper.emitted('update:answer')?.at(-1)).toEqual([
            'I went to the market.\nThey had no lemons.',
        ]);
    });

    it('replaces the live words instead of adding them twice', async () => {
        asked.mockResolvedValue({
            role: 'a barista',
            question: 'What did you order?',
            credits_used: '6',
            balance: '240.00000000',
        });
        fakeSpeech();
        fakeRecorder();

        const wrapper = render(config(), {
            answer: 'I went to the market.',
            canTranscribe: true,
        });
        await pressAsk();

        const recorder = wrapper.findComponent(AnswerRecorder);

        recorder.vm.$emit('transcriptLive', 'They had');
        await nextTick();
        recorder.vm.$emit('transcriptLive', 'They had no lemons.');
        await nextTick();
        recorder.vm.$emit('transcript', 'They had no lemons.');
        await nextTick();

        expect(wrapper.emitted('update:answer')?.at(-1)).toEqual([
            'I went to the market.\nThey had no lemons.',
        ]);
    });

    it('puts focus in the answer once the tutor has finished reading', async () => {
        asked.mockResolvedValue({
            role: 'a barista',
            question: 'What did you order?',
            credits_used: '6',
            balance: '240.00000000',
        });
        fakeSpeech();

        render(config());
        await pressAsk();

        const box = answerBox();

        expect(box).not.toBeNull();
        speechHandlers.at(-1)?.onEnd?.();
        await flushPromises();
        await nextTick();

        expect(document.activeElement).toBe(box);
    });
});
