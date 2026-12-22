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
import AnswerRecorder from '@/components/AnswerRecorder.vue';
import QuestionCard from '@/components/QuestionCard.vue';
import Create from '@/pages/sessions/Create.vue';
import {
    AiModeError,
    autofillQuestionFeedback,
    lockQuestion,
    nextRolePlayQuestion,
} from '@/lib/ai-mode';
import { setRecorder } from '@/lib/recording';
import { savePracticeSession } from '@/lib/session-autosave';
import type {
    AiFeedbackResult,
    AiModeConfig,
    PracticeQuestionData,
    PracticeSessionData,
} from '@/types';

/**
 * The role-play modal and the card's Generate Feedback button.
 *
 * Both spend credits on the same answer, so these tests follow one answer from
 * the modal's textarea to the card's boxes: the words stay in the card when the
 * modal closes, finishing marks the latest answer, and a card that already has
 * feedback asks before it pays to replace it.
 */

vi.mock('@/lib/ai-mode', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/ai-mode')>()),
    autofillQuestionFeedback: vi.fn(),
    lockQuestion: vi.fn(),
    nextRolePlayQuestion: vi.fn(),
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
const asked = vi.mocked(nextRolePlayQuestion);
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
        overall_feedback:
            'You got your idea across. Watch the past tense next time.',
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
        natural_version: 'I went yesterday.',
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
            session: null,
            ai: config(),
            ...props,
        },
    });

    await nextTick();
    await flushPromises();

    return mounted;
}

type CardWrapper = VueWrapper<InstanceType<typeof QuestionCard>>;

function card(wrapper: VueWrapper, index = 0): CardWrapper {
    const found = wrapper.findAllComponents(QuestionCard)[index] as
        | CardWrapper
        | undefined;

    if (found === undefined) {
        throw new Error(`No question card at position ${index}.`);
    }

    return found;
}

function dialog(): HTMLElement | null {
    return document.querySelector<HTMLElement>('[data-role-play-dialog]');
}

function answerBox(): HTMLTextAreaElement {
    const box = document.querySelector<HTMLTextAreaElement>(
        '[data-role-play-answer]',
    );

    if (box === null) {
        throw new Error('The role-play answer box is not open.');
    }

    return box;
}

function finishButton(): HTMLButtonElement | undefined {
    return (
        document.querySelector<HTMLButtonElement>('[data-role-play-finish]') ??
        undefined
    );
}

function generateButton(): HTMLButtonElement | undefined {
    return (
        document.querySelector<HTMLButtonElement>('[data-generate-feedback]') ??
        undefined
    );
}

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
    document.querySelector<HTMLButtonElement>('[data-role-play-ask]')?.click();
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve));
    await flushPromises();
    await nextTick();
}

async function typeInModal(value: string): Promise<void> {
    const box = answerBox();

    box.value = value;
    box.dispatchEvent(new Event('input', { bubbles: true }));
    await flushPromises();
    await nextTick();
}

async function settleFocus(): Promise<void> {
    await nextTick();
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 40));
    await flushPromises();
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
    save.mockResolvedValue({
        outcome: 'saved',
        saved: savedSession(),
        savedAt: '2026-10-12T10:00:05.000000Z',
    });
    lock.mockResolvedValue({ locked: true, ai_filled_at: null });
    asked.mockResolvedValue({
        role: 'a waiter',
        question: 'What would you like to drink?',
        credits_used: '6',
        balance: '234.00000000',
    });
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
    autofill.mockReset();
    lock.mockReset();
    asked.mockReset();
    save.mockReset();
    setRecorder(null);
    vi.restoreAllMocks();
});

describe('the role-play modal', () => {
    it('locks the question the tutor generated', async () => {
        const wrapper = await mountCreate();
        await setTopic('Ordering at a restaurant');
        await pressAsk();
        await flushPromises();
        await nextTick();

        expect(card(wrapper).props('aiLocked')).toBe(true);
        expect(lock).toHaveBeenCalledWith(7, 11);
    });

    it('records in the modal and writes the spoken words into the card answer', async () => {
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

        const wrapper = await mountCreate();
        await setTopic('Ordering at a restaurant');
        await pressAsk();

        expect(
            dialog()?.querySelector('[data-recorder-control="record"]'),
        ).not.toBeNull();

        const recorder = wrapper
            .findAllComponents(AnswerRecorder)
            .find(
                (candidate) => dialog()?.contains(candidate.element) === true,
            );

        expect(recorder).toBeDefined();

        recorder?.vm.$emit('transcript', 'I would like soup.');
        await nextTick();
        await flushPromises();

        expect(answerBox().value).toBe('I would like soup.');
        expect(card(wrapper).props('answerHtml')).toBe(
            '<p>I would like soup.</p>',
        );
    });

    it('mirrors the active question answer with the card and keeps it on close', async () => {
        const wrapper = await mountCreate();
        await setTopic('Ordering at a restaurant');
        await pressAsk();

        expect(dialog()).not.toBeNull();
        await typeInModal('I would like soup.\nNo bread.');

        expect(card(wrapper).props('answerHtml')).toBe(
            '<p>I would like soup.</p><p>No bread.</p>',
        );

        card(wrapper).vm.$emit(
            'update:answerHtml',
            '<p>I would like <strong>soup</strong>.</p>',
        );
        await nextTick();

        expect(answerBox().value).toBe('I would like soup.');

        document
            .querySelector<HTMLButtonElement>('[data-role-play-close]')
            ?.click();
        await flushPromises();
        await nextTick();

        expect(dialog()).toBeNull();
        expect(autofill).not.toHaveBeenCalled();
        expect(card(wrapper).props('answerHtml')).toBe(
            '<p>I would like <strong>soup</strong>.</p>',
        );
        expect(generateButton()).toBeDefined();
    });

    it('offers Finish Conversation only while the answer has words', async () => {
        await mountCreate();
        await setTopic('Ordering at a restaurant');
        await pressAsk();

        expect(finishButton()).toBeUndefined();

        await typeInModal('I would like soup.');
        expect(finishButton()).toBeDefined();

        await typeInModal('   ');
        expect(finishButton()).toBeUndefined();

        await typeInModal('I would like soup.');
        expect(finishButton()).toBeDefined();
    });

    it('finishes by generating both the overall remark and the boxes once', async () => {
        let resolveMarking: (value: AiFeedbackResult) => void = () => {};
        const pending = new Promise<AiFeedbackResult>((resolve) => {
            resolveMarking = resolve;
        });
        autofill.mockReturnValue(pending);

        const wrapper = await mountCreate();
        await setTopic('Ordering at a restaurant');
        await pressAsk();
        await typeInModal('I go yesterday.');

        finishButton()?.click();
        await nextTick();

        expect(autofill).toHaveBeenCalledTimes(1);
        expect(autofill).toHaveBeenCalledWith({
            topic: 'Ordering at a restaurant',
            question: 'What would you like to drink?',
            answer: 'I go yesterday.',
            turns: [],
        });
        expect(finishButton()?.disabled).toBe(true);
        expect(finishButton()?.textContent).toContain('Generating feedback');

        finishButton()?.click();
        document
            .querySelector<HTMLButtonElement>('[data-slot="dialog-close"]')
            ?.click();
        await nextTick();
        expect(autofill).toHaveBeenCalledTimes(1);
        expect(dialog()).not.toBeNull();

        resolveMarking(marked());
        await flushPromises();
        await nextTick();
        await settleFocus();

        expect(dialog()).toBeNull();
        expect(document.activeElement?.id).toMatch(/^overall-feedback-/);
        expect(card(wrapper).props('feedbackHtml')).toBe(
            '<p>You got your idea across. Watch the past tense next time.</p>',
        );
        expect(card(wrapper).props('feedback').mistake[0]).toMatchObject({
            text: 'I go yesterday',
            correction_html: 'I went yesterday',
        });
        expect(card(wrapper).props('feedback').natural_version).toBe(
            '<p>I went yesterday.</p>',
        );
        expect(generateButton()).toBeUndefined();
    });

    it('keeps the answer and stays open when marking fails, so it can be retried', async () => {
        autofill
            .mockRejectedValueOnce(
                new AiModeError(
                    'unusable_answer',
                    'AI Mode did not say anything useful this time.',
                ),
            )
            .mockResolvedValueOnce(marked());

        const wrapper = await mountCreate();
        await setTopic('Ordering at a restaurant');
        await pressAsk();
        await typeInModal('I go yesterday.');

        finishButton()?.click();
        await flushPromises();
        await nextTick();

        expect(dialog()).not.toBeNull();
        expect(answerBox().value).toBe('I go yesterday.');
        expect(document.body.textContent).toContain(
            'AI Mode did not say anything useful this time.',
        );
        expect(finishButton()?.disabled).toBe(false);

        finishButton()?.click();
        await flushPromises();
        await nextTick();

        expect(autofill).toHaveBeenCalledTimes(2);
        expect(dialog()).toBeNull();
        expect(card(wrapper).props('feedbackHtml')).toContain(
            'You got your idea across.',
        );
    });
});

describe('Generate Feedback on the question card', () => {
    it('appears for any non-empty answer without feedback, then hides after marking', async () => {
        autofill.mockResolvedValue(marked());

        const wrapper = await mountCreate({ session: savedSession() });

        expect(generateButton()?.textContent).toContain('Generate Feedback');

        generateButton()?.click();
        await flushPromises();
        await nextTick();
        await settleFocus();

        expect(autofill).toHaveBeenCalledWith(
            expect.objectContaining({
                question: 'What would you like to start with?',
                answer: 'I go yesterday to restaurant.',
                turns: [],
            }),
        );
        expect(document.activeElement?.id).toMatch(/^overall-feedback-/);
        expect(card(wrapper).props('feedbackHtml')).toBe(
            '<p>You got your idea across. Watch the past tense next time.</p>',
        );
        expect(card(wrapper).props('feedback').mistake[0]).toMatchObject({
            text: 'I go yesterday',
        });
        expect(generateButton()).toBeUndefined();
    });

    it('stays hidden for an empty answer', async () => {
        await mountCreate({
            session: savedSession({
                questions: [question({ answer_html: '<p><br></p>' })],
            }),
        });

        expect(generateButton()).toBeUndefined();
    });

    it('comes back after the answer changes and hides again when it is cleared', async () => {
        autofill.mockResolvedValue(marked());

        const wrapper = await mountCreate({ session: savedSession() });

        generateButton()?.click();
        await flushPromises();
        await nextTick();
        expect(generateButton()).toBeUndefined();

        card(wrapper).vm.$emit('update:answerHtml', '<p>I went yesterday.</p>');
        await nextTick();
        expect(generateButton()).toBeDefined();

        card(wrapper).vm.$emit('update:answerHtml', '<p><br></p>');
        await nextTick();
        expect(generateButton()).toBeUndefined();
    });

    it('warns before replacing existing feedback and only confirms into a call', async () => {
        autofill.mockResolvedValue(
            marked({ overall_feedback: 'A fresh remark.' }),
        );

        const wrapper = await mountCreate({
            session: savedSession({
                questions: [
                    question({
                        feedback_html: '<p>An older remark.</p>',
                        feedback: {
                            natural_version: '<p>I went to a restaurant.</p>',
                        },
                    }),
                ],
            }),
        });

        // Feedback on the saved answer already exists, so the button waits
        // until the answer is actually different.
        expect(generateButton()).toBeUndefined();

        card(wrapper).vm.$emit(
            'update:answerHtml',
            '<p>I went yesterday to a restaurant.</p>',
        );
        await nextTick();

        expect(generateButton()).toBeDefined();
        generateButton()?.click();
        await flushPromises();
        await nextTick();

        expect(autofill).not.toHaveBeenCalled();
        const warning = warningDialog();

        expect(warning).not.toBeNull();
        expect(warning?.textContent).toContain('use extra credit');

        buttonIn(warning!, 'Cancel').click();
        await flushPromises();
        await nextTick();

        expect(warningDialog()).toBeNull();
        expect(autofill).not.toHaveBeenCalled();
        expect(generateButton()).toBeDefined();

        generateButton()?.click();
        await flushPromises();
        await nextTick();

        const secondWarning = warningDialog();

        expect(secondWarning).not.toBeNull();
        buttonIn(secondWarning!, 'Generate Feedback').click();
        await flushPromises();
        await nextTick();
        await settleFocus();

        expect(autofill).toHaveBeenCalledTimes(1);
        expect(autofill).toHaveBeenCalledWith(
            expect.objectContaining({
                answer: 'I went yesterday to a restaurant.',
            }),
        );
        expect(document.activeElement?.id).toMatch(/^overall-feedback-/);
        expect(card(wrapper).props('feedbackHtml')).toBe(
            '<p>A fresh remark.</p>',
        );
        expect(card(wrapper).props('feedback').natural_version).toBe(
            '<p>I went yesterday.</p>',
        );
        expect(generateButton()).toBeUndefined();
    });
});
