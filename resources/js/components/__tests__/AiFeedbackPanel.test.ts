import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import AiFeedbackPanel from '@/components/AiFeedbackPanel.vue';
import {
    AiModeError,
    autofillQuestionFeedback,
    lockQuestion,
    unlockQuestion,
} from '@/lib/ai-mode';
import type { AiFeedbackResult, AiModeConfig, AiTurnContext } from '@/types';

/**
 * Asking the AI to mark one answer, and getting the boxes back locked.
 *
 * The panel is the only place a learner spends credits on feedback, so these tests
 * follow the money: what it refuses to offer, what it sends, what it writes into the
 * form, and the warning a learner has to accept before an AI-written box can be
 * edited again. Nothing here uploads audio — the answer arrives as words.
 */

vi.mock('@/lib/ai-mode', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/ai-mode')>()),
    autofillQuestionFeedback: vi.fn(),
    lockQuestion: vi.fn(),
    unlockQuestion: vi.fn(),
}));

const autofill = vi.mocked(autofillQuestionFeedback);
const lock = vi.mocked(lockQuestion);
const unlock = vi.mocked(unlockQuestion);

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

function paid(overrides: Partial<AiFeedbackResult> = {}): AiFeedbackResult {
    return {
        mistakes: [
            { original: 'I go', correction: 'I went', reason: 'Past tense' },
        ],
        vocabulary: [],
        phrases: [],
        grammar_notes: [],
        natural_version: 'I went there.',
        credits_used: '12',
        balance: '222.00000000',
        ...overrides,
    };
}

const saved = { sessionId: 7, questionId: 41 };

let wrapper: ReturnType<typeof mount> | undefined;

function mountPanel(
    props: Partial<{
        ai: AiModeConfig;
        number: number;
        topic: string;
        questionText: string;
        answerText: string;
        turns: AiTurnContext[];
        locked: boolean;
        lockTarget: () => Promise<{
            sessionId: number | null;
            questionId: number | undefined;
        }>;
    }> = {},
) {
    wrapper = mount(AiFeedbackPanel, {
        attachTo: document.body,
        props: {
            ai: config(),
            number: 2,
            topic: 'Ordering at a restaurant',
            questionText: 'What would you like to start with?',
            answerText: 'I go yesterday to restaurant.',
            turns: [],
            locked: false,
            lockTarget: () => Promise.resolve(saved),
            ...props,
        },
    });

    return wrapper;
}

function askButton(): HTMLButtonElement | null {
    return document.querySelector<HTMLButtonElement>('[data-ai-autofill]');
}

async function pressAsk(): Promise<void> {
    askButton()?.click();
    await flushPromises();
}

afterEach(() => {
    wrapper?.unmount();
    wrapper = undefined;
    document.body.innerHTML = '';
    autofill.mockReset();
    lock.mockReset();
    unlock.mockReset();
    vi.restoreAllMocks();
});

describe('who is offered the marking', () => {
    it('gives a learner without Premium nothing to press', () => {
        mountPanel({
            ai: config({ blocker: 'premium_required', features: {} }),
        });

        expect(askButton()).toBeNull();
        expect(document.body.textContent).not.toContain('AI feedback');
    });

    it('shows a disabled option until the admin configures the feature', async () => {
        mountPanel({
            ai: config({
                features: {
                    feedback_autofill: {
                        ready: false,
                        reason: 'not_configured',
                    },
                },
            }),
        });

        expect(askButton()?.disabled).toBe(true);
        expect(document.body.textContent).toContain(
            'Ask an administrator to configure this AI feature.',
        );

        await pressAsk();

        expect(autofill).not.toHaveBeenCalled();
    });

    it('shows the way to buy credits rather than a button that cannot spend them', async () => {
        mountPanel({
            ai: config({
                blocker: 'credits_exhausted',
                features: {
                    feedback_autofill: {
                        ready: false,
                        reason: 'credits_exhausted',
                    },
                },
            }),
        });
        await flushPromises();

        expect(askButton()).toBeNull();
        expect(document.body.textContent).toContain('out of AI credits');
        expect(document.querySelector('a')?.getAttribute('href')).toBe(
            'http://localhost/plans',
        );
    });
});

describe('asking for the marking', () => {
    it('waits until both the question and the answer hold words', async () => {
        mountPanel({ answerText: '   ' });
        await flushPromises();

        expect(askButton()?.disabled).toBe(true);
        expect(document.body.textContent).toContain(
            'Answer the question first',
        );
    });

    it('sends the question, the answer and the earlier turns', async () => {
        autofill.mockResolvedValue(paid());
        lock.mockResolvedValue({ locked: true, ai_filled_at: null });

        mountPanel({
            turns: [{ question: 'Table for one?', answer: 'Yes please.' }],
        });
        await pressAsk();

        expect(autofill).toHaveBeenCalledWith({
            topic: 'Ordering at a restaurant',
            question: 'What would you like to start with?',
            answer: 'I go yesterday to restaurant.',
            turns: [{ question: 'Table for one?', answer: 'Yes please.' }],
        });
    });

    it('writes the boxes the model returned and locks them', async () => {
        autofill.mockResolvedValue(paid());
        lock.mockResolvedValue({ locked: true, ai_filled_at: null });

        const panel = mountPanel();
        await pressAsk();

        expect(panel.emitted('filled')?.[0]?.[0]).toMatchObject({
            mistake: [
                {
                    text: 'I go',
                    correction_html: 'I went',
                    reason: 'Past tense',
                },
            ],
            natural_version: '<p>I went there.</p>',
        });
        expect(panel.emitted('lock')).toEqual([[true]]);
        expect(lock).toHaveBeenCalledWith(7, 41);
        expect(document.body.textContent).toContain('12 credits used');
    });

    it('locks the boxes on the page when the session has not saved yet', async () => {
        autofill.mockResolvedValue(paid());

        const panel = mountPanel({
            lockTarget: () =>
                Promise.resolve({ sessionId: null, questionId: undefined }),
        });
        await pressAsk();

        expect(panel.emitted('lock')).toEqual([[true]]);
        expect(lock).not.toHaveBeenCalled();
        expect(document.body.textContent).toContain('saved');
    });

    it('says what stopped it rather than filling nothing', async () => {
        autofill.mockRejectedValue(
            new AiModeError(
                'credits_exhausted',
                'You are out of AI credits.',
                'http://localhost/plans',
            ),
        );

        const panel = mountPanel();
        await pressAsk();

        expect(panel.emitted('filled')).toBeUndefined();
        expect(panel.emitted('lock')).toBeUndefined();
        expect(document.body.textContent).toContain(
            'You are out of AI credits.',
        );
        expect(
            document.body.querySelector('a[href="http://localhost/plans"]'),
        ).not.toBeNull();
    });
});

describe('a locked question', () => {
    it('explains the lock and offers it as the only way to edit', () => {
        mountPanel({ locked: true });

        expect(document.body.textContent).toContain('written by the AI');
        expect(document.querySelector('[data-ai-unlock]')).not.toBeNull();
    });

    it('warns before it unlocks, and changes nothing until the warning is accepted', async () => {
        unlock.mockResolvedValue({ locked: false, ai_filled_at: null });

        const panel = mountPanel({ locked: true });

        document.querySelector<HTMLButtonElement>('[data-ai-unlock]')?.click();
        await flushPromises();

        expect(document.body.textContent).toContain(
            'Unlocking lets you change',
        );
        expect(panel.emitted('lock')).toBeUndefined();
        expect(unlock).not.toHaveBeenCalled();

        document
            .querySelector<HTMLButtonElement>('[data-ai-unlock-cancel]')
            ?.click();
        await flushPromises();

        expect(panel.emitted('lock')).toBeUndefined();
        expect(unlock).not.toHaveBeenCalled();
    });

    it('opens the boxes for editing once the learner accepts the warning', async () => {
        unlock.mockResolvedValue({ locked: false, ai_filled_at: null });

        const panel = mountPanel({ locked: true });

        document.querySelector<HTMLButtonElement>('[data-ai-unlock]')?.click();
        await flushPromises();
        document
            .querySelector<HTMLButtonElement>('[data-ai-unlock-confirm]')
            ?.click();
        await flushPromises();

        expect(unlock).toHaveBeenCalledWith(7, 41);
        expect(panel.emitted('lock')).toEqual([[false]]);
    });

    it('keeps the lock when the server will not release it', async () => {
        unlock.mockRejectedValue(
            new AiModeError(
                'unavailable',
                'AI Mode is not answering right now.',
            ),
        );

        const panel = mountPanel({ locked: true });

        document.querySelector<HTMLButtonElement>('[data-ai-unlock]')?.click();
        await flushPromises();
        document
            .querySelector<HTMLButtonElement>('[data-ai-unlock-confirm]')
            ?.click();
        await flushPromises();

        expect(panel.emitted('lock')).toBeUndefined();
        expect(document.body.textContent).toContain(
            'AI Mode is not answering right now.',
        );
    });
});
