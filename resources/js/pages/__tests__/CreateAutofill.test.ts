import { nextTick } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import AiFeedbackPanel from '@/components/AiFeedbackPanel.vue';
import FeedbackBox from '@/components/FeedbackBox.vue';
import QuestionCard from '@/components/QuestionCard.vue';
import { toast } from 'vue-sonner';
import Create from '@/pages/sessions/Create.vue';
import {
    AiModeError,
    autofillQuestionFeedback,
    lockQuestion,
    unlockQuestion,
} from '@/lib/ai-mode';
import { savePracticeSession } from '@/lib/session-autosave';
import type {
    AiFeedbackResult,
    AiModeConfig,
    PracticeQuestionData,
    PracticeSessionData,
} from '@/types';

/**
 * The marking the AI writes, seen through the editor the learner is actually in.
 *
 * A card is where the credits are spent and where the lock lands, so these tests
 * follow one question from the press to the boxes it fills: the words go in, the
 * boxes shut, the saved question is the one locked, and only an accepted warning
 * opens them again.
 */

vi.mock('vue-sonner', async (importOriginal) => ({
    ...(await importOriginal<typeof import('vue-sonner')>()),
    toast: {
        warning: vi.fn(),
        error: vi.fn(),
        info: vi.fn(),
        success: vi.fn(),
    },
}));

vi.mock('@/lib/ai-mode', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/ai-mode')>()),
    autofillQuestionFeedback: vi.fn(),
    lockQuestion: vi.fn(),
    unlockQuestion: vi.fn(),
}));

vi.mock('@/lib/session-autosave', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/session-autosave')>()),
    savePracticeSession: vi.fn(),
}));

vi.mock('@/lib/stt', () => ({
    MODEL_DOWNLOAD_HINT_MB: 100,
    getTranscriber: () => ({
        isSupported: () => false,
        transcribe: () => Promise.resolve(''),
        dispose: (): void => {},
    }),
    setTranscriber: (): void => {},
    releaseTranscriber: (): void => {},
    TranscriptionError: class extends Error {},
}));

const autofill = vi.mocked(autofillQuestionFeedback);
const lock = vi.mocked(lockQuestion);
const unlock = vi.mocked(unlockQuestion);
const save = vi.mocked(savePracticeSession);

function config(): AiModeConfig {
    return {
        blocker: null,
        features: {
            topic_suggestion: { ready: true, reason: null },
            role_play_question: { ready: true, reason: null },
            feedback_autofill: { ready: true, reason: null },
        },
        plans_url: 'http://localhost/plans',
    };
}

function question(
    overrides: Partial<PracticeQuestionData> = {},
): PracticeQuestionData {
    return {
        id: 11,
        position: 1,
        question_html: '<p>What would you like to start with?</p>',
        answer_html: '<p>I go yesterday to restaurant.</p>',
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

function marked(overrides: Partial<AiFeedbackResult> = {}): AiFeedbackResult {
    return {
        mistakes: [
            {
                original: 'I go yesterday',
                correction: 'I went yesterday',
                reason: 'Past tense',
            },
        ],
        vocabulary: [],
        phrases: [],
        grammar_notes: [],
        natural_version: 'I went there yesterday.',
        credits_used: '12',
        balance: '222.00000000',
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
        props: {
            topics: [],
            session: savedSession(),
            ai: config(),
            ...props,
        },
    });

    await nextTick();
    await flushPromises();

    return mounted;
}

/** The topic field the editor opened with, typed the way the learner types it. */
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

/** What the learner typed into a card, as the card reports it. */
async function typeInto(
    wrapper: VueWrapper,
    index: number,
    questionHtml: string,
    answerHtml: string,
): Promise<void> {
    const card = wrapper.findAllComponents(QuestionCard)[index];

    card?.vm.$emit('update:questionHtml', questionHtml);
    card?.vm.$emit('update:answerHtml', answerHtml);
    await nextTick();
}

/** A long session opens with its cards collapsed, so the learner opens one. */
async function expand(wrapper: VueWrapper, number: number): Promise<void> {
    await wrapper
        .get(`[aria-label="Expand question ${number}"]`)
        .trigger('click');
    await flushPromises();
    await nextTick();
}

/** The panel on the card the learner is marking, by its position on the page. */
function panelOn(wrapper: VueWrapper, index = 0) {
    const panel = wrapper.findAllComponents(AiFeedbackPanel)[index];

    if (panel === undefined) {
        throw new Error(`No AI panel at position ${index} on the page.`);
    }

    return panel;
}

/** The words the boxes hold on the first card, read back from the page. */
function lockedBoxes(wrapper: VueWrapper): boolean {
    return (
        wrapper
            .findAllComponents(FeedbackBox)
            .filter((box) => box.props('locked') === true).length === 5
    );
}

function warningDialog(): HTMLElement | null {
    return document.querySelector<HTMLElement>(
        '[data-slot="alert-dialog-content"]',
    );
}

function buttonIn(root: ParentNode, text: string): HTMLButtonElement {
    const found = Array.from(root.querySelectorAll('button')).find((button) =>
        (button.textContent ?? '').includes(text),
    );

    if (found === undefined) {
        throw new Error(`No button saying "${text}".`);
    }

    return found;
}

beforeEach(() => {
    // Every save the editor makes is confirmed, and the kept rows come back
    // with the ids the lock is asked for.
    save.mockResolvedValue({
        outcome: 'saved',
        saved: savedSession(),
        savedAt: '2026-10-12T10:00:05.000000Z',
    });
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
    autofill.mockReset();
    lock.mockReset();
    unlock.mockReset();
    save.mockReset();
    vi.restoreAllMocks();
});

describe('marking an answer in the editor', () => {
    it('writes the boxes the tutor returned into that card', async () => {
        autofill.mockResolvedValue(marked());
        lock.mockResolvedValue({ locked: true, ai_filled_at: null });

        const wrapper = await mountCreate();

        await panelOn(wrapper).get('[data-ai-autofill]').trigger('click');
        await flushPromises();
        await nextTick();

        expect(document.body.textContent).toContain('I went yesterday');
        expect(document.body.textContent).toContain('Past tense');
        expect(document.body.textContent).toContain('I went there yesterday.');
    });

    it('tags and warns about an AI grammar note that still needs a bold key part', async () => {
        autofill.mockResolvedValue(
            marked({
                grammar_notes: [
                    {
                        html: '<p>Use the past simple.</p><p>Examples:</p><ul><li>I went yesterday.</li></ul>',
                        needs_bold: true,
                    },
                ],
            }),
        );
        lock.mockResolvedValue({ locked: true, ai_filled_at: null });

        const wrapper = await mountCreate();

        await panelOn(wrapper).get('[data-ai-autofill]').trigger('click');
        await flushPromises();
        await nextTick();

        expect(document.body.textContent).toContain('Bold key part for Review');
        expect(toast.warning).toHaveBeenCalledWith(
            'AI feedback added. 1 grammar note needs a bold key part before it can be used in Review.',
        );
    });

    it('shuts every box on the card the moment the words land', async () => {
        autofill.mockResolvedValue(marked());
        lock.mockResolvedValue({ locked: true, ai_filled_at: null });

        const wrapper = await mountCreate();

        await panelOn(wrapper).get('[data-ai-autofill]').trigger('click');
        await flushPromises();
        await nextTick();

        expect(lockedBoxes(wrapper)).toBe(true);
        // A box that holds the AI's words shows them read: the locked region has
        // no field behind it, so there is nothing to type into.
        const markedBox = wrapper
            .findAllComponents(FeedbackBox)
            .find((box) => box.find('[data-feedback-locked]').exists());

        expect(markedBox).toBeDefined();
        expect(markedBox?.find('input, textarea, .ProseMirror').exists()).toBe(
            false,
        );
    });

    it('locks the question on the server, not only on the page', async () => {
        autofill.mockResolvedValue(marked());
        lock.mockResolvedValue({ locked: true, ai_filled_at: null });

        const wrapper = await mountCreate();

        await panelOn(wrapper).get('[data-ai-autofill]').trigger('click');
        await flushPromises();
        await nextTick();

        expect(lock).toHaveBeenCalledWith(7, 11);
    });

    it('saves a card the learner has just typed before it locks it', async () => {
        autofill.mockResolvedValue(marked());
        lock.mockResolvedValue({ locked: true, ai_filled_at: null });
        save.mockResolvedValue({
            outcome: 'saved',
            saved: savedSession({
                id: 7,
                version: 4,
                questions: [question({ id: 21, position: 1 })],
            }),
            savedAt: '2026-10-12T10:00:05.000000Z',
        });

        // A session the page has never been told an id for, as in a new one.
        const wrapper = await mountCreate({ session: null });
        await setTopic('Ordering at a restaurant');
        await typeInto(
            wrapper,
            0,
            '<p>What would you like to start with?</p>',
            '<p>I go yesterday to restaurant.</p>',
        );

        await panelOn(wrapper).get('[data-ai-autofill]').trigger('click');
        await flushPromises();
        await nextTick();

        expect(save).toHaveBeenCalled();
        expect(lock).toHaveBeenCalledWith(7, 21);
    });

    it('marks the second question with the turn before it as context', async () => {
        autofill.mockResolvedValue(marked());
        lock.mockResolvedValue({ locked: true, ai_filled_at: null });

        const wrapper = await mountCreate({
            session: savedSession({
                questions: [
                    question(),
                    question({
                        id: 12,
                        position: 2,
                        question_html: '<p>Have you eaten here before?</p>',
                        answer_html: '<p>No, this is my first time.</p>',
                    }),
                ],
            }),
        });

        // Both cards open collapsed once the session holds two, so the learner
        // opens the one they are marking.
        await expand(wrapper, 1);
        await expand(wrapper, 2);

        await panelOn(wrapper, 1).get('[data-ai-autofill]').trigger('click');
        await flushPromises();
        await nextTick();

        expect(autofill).toHaveBeenCalledWith(
            expect.objectContaining({
                question: 'Have you eaten here before?',
                answer: 'No, this is my first time.',
                turns: [
                    {
                        question: 'What would you like to start with?',
                        answer: 'I go yesterday to restaurant.',
                    },
                ],
            }),
        );
    });
});

describe('a question that comes back locked', () => {
    it('keeps the boxes locked from the saved session', async () => {
        const wrapper = await mountCreate({
            session: savedSession({
                questions: [question({ ai_locked: true })],
            }),
        });

        expect(lockedBoxes(wrapper)).toBe(true);
        expect(document.body.textContent).toContain('written by the AI');
        expect(wrapper.findAll('[data-question-unlock]')).toHaveLength(1);
        expect(wrapper.find('[data-ai-unlock]').exists()).toBe(false);
    });

    it('warns before unlocking and changes nothing until the warning is accepted', async () => {
        unlock.mockResolvedValue({ locked: false, ai_filled_at: null });

        const wrapper = await mountCreate({
            session: savedSession({
                questions: [question({ ai_locked: true })],
            }),
        });

        await wrapper.get('[data-question-unlock]').trigger('click');
        await flushPromises();
        await nextTick();

        const warning = warningDialog();

        expect(warning).not.toBeNull();
        expect(warning?.textContent).toContain('Unlock this question?');
        expect(unlock).not.toHaveBeenCalled();
        expect(lockedBoxes(wrapper)).toBe(true);

        buttonIn(warning!, 'Keep it locked').click();
        await flushPromises();
        await nextTick();

        expect(warningDialog()).toBeNull();
        expect(unlock).not.toHaveBeenCalled();
        expect(lockedBoxes(wrapper)).toBe(true);
    });

    it('opens the boxes again once the learner accepts the warning', async () => {
        unlock.mockResolvedValue({ locked: false, ai_filled_at: null });

        const wrapper = await mountCreate({
            session: savedSession({
                questions: [question({ ai_locked: true })],
            }),
        });

        await wrapper.get('[data-question-unlock]').trigger('click');
        await flushPromises();
        await nextTick();

        buttonIn(warningDialog()!, 'Unlock this question').click();
        await flushPromises();
        await nextTick();

        expect(unlock).toHaveBeenCalledWith(7, 11);
        expect(lockedBoxes(wrapper)).toBe(false);
        expect(wrapper.find('[data-question-lock]').exists()).toBe(true);
    });

    it('asks for the marking again once the boxes are open', async () => {
        unlock.mockResolvedValue({ locked: false, ai_filled_at: null });

        const wrapper = await mountCreate({
            session: savedSession({
                questions: [question({ ai_locked: true })],
            }),
        });

        await wrapper.get('[data-question-unlock]').trigger('click');
        await flushPromises();
        await nextTick();

        buttonIn(warningDialog()!, 'Unlock this question').click();
        await flushPromises();
        await nextTick();

        expect(panelOn(wrapper).find('[data-ai-autofill]').exists()).toBe(true);
    });

    it('keeps the lock when the server will not release it', async () => {
        unlock.mockRejectedValue(
            new AiModeError(
                'unavailable',
                'AI Mode is not answering right now.',
            ),
        );

        const wrapper = await mountCreate({
            session: savedSession({
                questions: [question({ ai_locked: true })],
            }),
        });

        await wrapper.get('[data-question-unlock]').trigger('click');
        await flushPromises();
        await nextTick();

        buttonIn(warningDialog()!, 'Unlock this question').click();
        await flushPromises();
        await nextTick();

        expect(unlock).toHaveBeenCalledWith(7, 11);
        expect(lockedBoxes(wrapper)).toBe(true);
    });
});

describe('marking from the guided steps', () => {
    it('offers the marking on the answer step and keeps the next boxes locked', async () => {
        autofill.mockResolvedValue(marked());
        lock.mockResolvedValue({ locked: true, ai_filled_at: null });

        window.history.pushState(
            {},
            '',
            '/sessions/7/edit?guided=1&question=1&step=answer',
        );

        const wrapper = await mountCreate();
        await flushPromises();
        await nextTick();

        const step = wrapper.find('[data-ai-autofill]');

        expect(step.exists()).toBe(true);

        await step.trigger('click');
        await flushPromises();
        await nextTick();

        // The step itself has no feedback box; the lock is what it hands on.
        expect(lock).toHaveBeenCalledWith(7, 11);
        expect(document.body.textContent).toContain('written by the AI');

        // The box step that follows shows the marking as it was written.
        const next = wrapper
            .findAll('button')
            .find((candidate) => /^(Next|Skip)$/.test(candidate.text().trim()));

        expect(next).toBeDefined();
        await next?.trigger('click');
        await flushPromises();
        await nextTick();

        expect(document.body.textContent).toContain('I went yesterday');
        expect(
            wrapper.find('[data-feedback-locked] .ProseMirror').exists(),
        ).toBe(false);

        window.history.pushState({}, '', '/');
    });
});
