import { nextTick } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import AnswerRecorder from '@/components/AnswerRecorder.vue';
import Create from '@/pages/sessions/Create.vue';
import { nextRolePlayQuestion } from '@/lib/ai-mode';
import type {
    AiModeConfig,
    PracticeQuestionData,
    PracticeSessionData,
} from '@/types';

/**
 * What the editor does with a question the tutor wrote.
 *
 * The page carries the answer to whether this learner may use role-play, so the first
 * thing these tests check is that a learner outside Premium is not even sent the module
 * that would download the avatar. The rest is the handover: the question that was spoken
 * lands on a card the learner keeps, beside the ones they pasted.
 */

const asked = vi.mocked(nextRolePlayQuestion);

/** How many times the editor gave the on-device model back. */
let released = 0;

vi.mock('@/lib/ai-mode', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/ai-mode')>()),
    nextRolePlayQuestion: vi.fn(),
}));

vi.mock('@/lib/stt', () => ({
    MODEL_DOWNLOAD_HINT_MB: 100,
    getTranscriber: () => ({
        isSupported: () => false,
        transcribe: () => Promise.resolve(''),
        dispose: (): void => {},
    }),
    setTranscriber: (): void => {},
    releaseTranscriber: (): void => {
        released += 1;
    },
    TranscriptionError: class extends Error {},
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

function question(
    overrides: Partial<PracticeQuestionData> = {},
): PracticeQuestionData {
    return {
        id: 11,
        position: 1,
        question_html: '<p>What would you like to start with?</p>',
        answer_html: '<p>I want a soup.</p>',
        feedback_html: '',
        feedback: {},
        ...overrides,
    };
}

function savedSession(
    overrides: Partial<PracticeSessionData> = {},
): PracticeSessionData {
    return {
        id: 7,
        status: 'unfinished',
        session_date: '2026-10-12T10:00:00.000000Z',
        finished_at: null,
        last_changed_at: '2026-10-12T10:00:00.000000Z',
        archived_at: null,
        version: 3,
        topic: { id: 1, name: 'Ordering at a restaurant' },
        questions: [question()],
        ...overrides,
    };
}

let mounted: VueWrapper | undefined;

async function mountCreate(
    props: Partial<{
        topics: [];
        session: PracticeSessionData | null;
        ai: AiModeConfig;
    }> = {},
): Promise<VueWrapper> {
    mounted = mount(Create, {
        attachTo: document.body,
        props: { topics: [], session: null, ...props },
    });

    await nextTick();
    await flushPromises();

    return mounted;
}

function askButton(): HTMLButtonElement | undefined {
    return (
        document.querySelector<HTMLButtonElement>('[data-role-play-ask]') ??
        undefined
    );
}

/** A session with no topic waits for one, so type it the way the learner would. */
async function setTopic(name: string): Promise<void> {
    const box = document.getElementById('topic');

    if (!(box instanceof HTMLInputElement)) {
        throw new Error('The topic field is not on the page.');
    }

    box.value = name;
    box.dispatchEvent(new Event('input', { bubbles: true }));
    await flushPromises();
    await nextTick();
}

async function pressAsk(): Promise<void> {
    askButton()?.click();
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve));
    await flushPromises();
    await nextTick();
}

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
    asked.mockReset();
    released = 0;
    vi.restoreAllMocks();
});

describe('who is offered role-play', () => {
    it('gives a learner without Premium nothing to press', async () => {
        await mountCreate({
            session: savedSession(),
            ai: { ...config(), blocker: 'premium_required', features: {} },
        });

        expect(askButton()).toBeUndefined();
        expect(document.body.textContent).not.toContain('AI role-play');
    });

    it('gives a Premium learner the tutor a question to ask', async () => {
        await mountCreate({ session: savedSession(), ai: config() });

        expect(document.body.textContent).toContain('AI role-play');
        expect(askButton()?.disabled).toBe(false);
    });

    it('shows a disabled option until the admin switches the feature on', async () => {
        await mountCreate({
            session: savedSession(),
            ai: config({
                features: {
                    topic_suggestion: { ready: true, reason: null },
                    role_play_question: {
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
    });
});

describe('the question the tutor asked', () => {
    it('fills the empty card the editor opened with', async () => {
        asked.mockResolvedValue({
            role: 'a waiter',
            question: 'What would you like to drink?',
            credits_used: '6',
            balance: '234.00000000',
        });

        await mountCreate({ ai: config() });
        await setTopic('Ordering at a restaurant');
        await pressAsk();

        expect(document.getElementById('question-q1')?.textContent).toContain(
            'What would you like to drink?',
        );
    });

    it('adds a card beside the questions already kept', async () => {
        asked.mockResolvedValue({
            role: 'a waiter',
            question: 'Have you eaten here before?',
            credits_used: '6',
            balance: '234.00000000',
        });

        await mountCreate({ session: savedSession(), ai: config() });
        await pressAsk();

        expect(document.getElementById('question-q2')?.textContent).toContain(
            'Have you eaten here before?',
        );
    });

    it('sends the earlier questions with the call so the next one differs', async () => {
        asked.mockResolvedValue({
            role: 'a waiter',
            question: 'Have you eaten here before?',
            credits_used: '6',
            balance: '234.00000000',
        });

        await mountCreate({ session: savedSession(), ai: config() });
        await pressAsk();

        expect(asked).toHaveBeenCalledWith('Ordering at a restaurant', [
            'What would you like to start with?',
        ]);
    });
});

describe('the words taken from a recording', () => {
    /** Whether any recorder on the page offers to turn a take into words. */
    function offersWords(): boolean {
        return (
            mounted
                ?.findAllComponents(AnswerRecorder)
                .some((recorder) => recorder.props('canTranscribe') === true) ??
            false
        );
    }

    it('keeps the on-device model away from a learner outside AI Mode', async () => {
        await mountCreate({ session: savedSession() });

        expect(offersWords()).toBe(false);
    });

    it('keeps it for a Premium learner who has run out of credits', async () => {
        await mountCreate({
            session: savedSession(),
            ai: config({ blocker: 'credits_exhausted' }),
        });

        expect(offersWords()).toBe(true);
    });

    it('gives up the model when the learner leaves the editor', async () => {
        const wrapper = await mountCreate({
            session: savedSession(),
            ai: config(),
        });

        // A page unmounted by the test before this one releases in a microtask,
        // so the count starts from this editor alone.
        await flushPromises();
        released = 0;

        wrapper.unmount();
        mounted = undefined;
        await flushPromises();

        expect(released).toBe(1);
    });
});

describe('the guided step', () => {
    it('lets the tutor ask on the question step and keeps the learner there to answer', async () => {
        asked.mockResolvedValue({
            role: 'a waiter',
            question: 'What did the chef recommend?',
            credits_used: '6',
            balance: '234.00000000',
        });

        const wrapper = await mountCreate({
            session: savedSession(),
            ai: config(),
        });

        const enter = wrapper
            .findAll('button')
            .find((candidate) => candidate.text().includes('Paste in order'));

        await enter?.trigger('click');
        await flushPromises();
        await nextTick();

        expect(document.body.textContent).toContain('AI role-play');
        await pressAsk();

        // The step was holding a pasted question, so the tutor's words start a
        // new turn rather than overwriting what the learner kept.
        expect(document.body.textContent).toContain(
            'What did the chef recommend?',
        );
        // The reused editor follows the new card, so the step the learner is
        // shown is the one holding the tutor's words.
        expect(document.getElementById('question-q2')?.textContent).toContain(
            'What did the chef recommend?',
        );
        expect(window.location.search).toContain('question=2');
        // And the step stays on the question so the reading is not cut off.
        expect(window.location.search).toContain('step=question');
    });
});
