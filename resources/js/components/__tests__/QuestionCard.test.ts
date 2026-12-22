import { nextTick } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import AiFeedbackPanel from '@/components/AiFeedbackPanel.vue';
import AnswerRecorder from '@/components/AnswerRecorder.vue';
import FeedbackBox from '@/components/FeedbackBox.vue';
import QuestionCard from '@/components/QuestionCard.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import { emptyFeedbackValues, feedbackBoxes } from '@/lib/feedback';
import { setRecorder, type RecordingHandlers } from '@/lib/recording';
import { setSpeech, type SpeechRequest } from '@/lib/speech';
import { newVocabularyEntry } from '@/lib/vocabulary';
import type {
    AiLockTarget,
    AiModeConfig,
    AiTurnContext,
    FeedbackValues,
} from '@/types';

/** The card asks for the microphone only through this double. */
function fakeRecorderStarts() {
    const starts: { limit: number; handlers: RecordingHandlers }[] = [];

    setRecorder({
        isSupported: () => true,
        isSecureContext: () => true,
        hasMicrophone: () => true,
        isRecording: () => false,
        isPaused: () => false,
        start: (limit, handlers) => {
            starts.push({ limit, handlers });
        },
        pause: () => {},
        resume: () => {},
        stop: () => {},
        discard: () => {},
        snapshot: () => null,
        permissionState: () => Promise.resolve('prompt'),
    });

    return starts;
}

/**
 * Each feedback box takes a whole row. That keeps the layout simple and means
 * a box with entries can never stretch or squeeze the boxes around it, which
 * a shared grid row used to do.
 */
function mountCard(
    feedback = emptyFeedbackValues(),
    ai: Partial<{
        ai: AiModeConfig;
        topic: string;
        turns: AiTurnContext[];
        aiLocked: boolean;
        lockTarget: () => Promise<AiLockTarget>;
    }> = {},
) {
    return mount(QuestionCard, {
        attachTo: document.body,
        props: {
            number: 1,
            uid: 'q1',
            questionHtml: '<p>Question?</p>',
            answerHtml: '<p>Answer.</p>',
            feedbackHtml: '',
            feedback,
            ...ai,
        },
    });
}

const premium: AiModeConfig = {
    blocker: null,
    features: {
        topic_suggestion: { ready: true, reason: null },
        role_play_question: { ready: true, reason: null },
        feedback_autofill: { ready: true, reason: null },
    },
    plans_url: 'http://localhost/plans',
};

describe('the feedback boxes', () => {
    it('shows every box, one per row', () => {
        const wrapper = mountCard();

        expect(wrapper.findAllComponents(FeedbackBox)).toHaveLength(
            feedbackBoxes.length,
        );
    });

    it('never shares a grid row with another box', () => {
        const wrapper = mountCard();
        const stack = wrapper.get('.space-y-3');

        // A two-column grid would stretch an empty box to match its neighbour.
        expect(stack.classes()).not.toContain('grid');
        expect(stack.classes()).not.toContain('grid-cols-2');
    });
});

describe('a question with entries', () => {
    it('passes the entries through to the box that holds them', () => {
        const wrapper = mountCard({
            ...emptyFeedbackValues(),
            vocabulary: [
                newVocabularyEntry({
                    text: 'reservation',
                    meaning: 'a booking',
                }),
                newVocabularyEntry({ text: 'journey', meaning: 'a trip' }),
            ],
        });

        expect(wrapper.text()).toContain('reservation');
        expect(wrapper.text()).toContain('journey');
    });
});

describe('overall feedback', () => {
    it('shows the overall feedback editor', () => {
        const wrapper = mountCard();

        expect(wrapper.text()).toContain('Overall feedback');

        const editor = wrapper
            .findAllComponents({ name: 'RichTextEditor' })
            .find(
                (candidate) => candidate.props('label') === 'Overall feedback',
            );

        expect(editor).toBeDefined();
    });

    it('emits updates when the overall feedback changes', async () => {
        const wrapper = mountCard();

        const editor = wrapper
            .findAllComponents({ name: 'RichTextEditor' })
            .find(
                (candidate) => candidate.props('label') === 'Overall feedback',
            );

        expect(editor).toBeDefined();
        await editor?.vm.$emit('update:modelValue', '<p>Good effort.</p>');

        expect(wrapper.emitted('update:feedbackHtml')?.[0]).toEqual([
            '<p>Good effort.</p>',
        ]);
    });

    it('shows the overall feedback error text', () => {
        const wrapper = mount(QuestionCard, {
            attachTo: document.body,
            props: {
                number: 1,
                uid: 'q1',
                questionHtml: '',
                answerHtml: '',
                feedbackHtml: '',
                feedback: emptyFeedbackValues(),
                feedbackError:
                    'This overall feedback is too long to save at once.',
            },
        });

        const alert = wrapper.get('[role="alert"]');

        expect(alert.text()).toBe(
            'This overall feedback is too long to save at once.',
        );
    });
});

describe('recording an answer', () => {
    afterEach(() => {
        setRecorder(null);
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    it('offers a record action beside the answer', () => {
        const starts = fakeRecorderStarts();
        const wrapper = mountCard();

        const button = wrapper.find(
            'button[aria-label="Record an answer to question 1"]',
        );

        expect(button.exists()).toBe(true);
        expect(starts).toHaveLength(0);
    });

    it('touches nothing saved: recording asks the microphone and writes no answer', async () => {
        const starts = fakeRecorderStarts();
        const fetchSpy = vi
            .spyOn(globalThis, 'fetch')
            .mockResolvedValue(new Response());
        const wrapper = mountCard();

        await wrapper
            .get('button[aria-label="Record an answer to question 1"]')
            .trigger('click');

        expect(starts).toHaveLength(1);
        // Recording moves no saved field: the card emits no content update.
        expect(
            Object.keys(wrapper.emitted()).filter((event) =>
                event.startsWith('update:'),
            ),
        ).toEqual([]);
        expect(fetchSpy).not.toHaveBeenCalled();
    });
});

describe('a spoken answer', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('only reaches for the model when the page is in AI Mode', () => {
        const plain = mountCard();
        const offered = mount(QuestionCard, {
            attachTo: document.body,
            props: {
                number: 1,
                uid: 'q1',
                questionHtml: '',
                answerHtml: '',
                feedbackHtml: '',
                feedback: emptyFeedbackValues(),
                canTranscribe: true,
            },
        });

        expect(
            plain
                .findAllComponents(AnswerRecorder)
                .some((recorder) => recorder.props('canTranscribe') === true),
        ).toBe(false);
        expect(
            offered
                .findAllComponents(AnswerRecorder)
                .some((recorder) => recorder.props('canTranscribe') === true),
        ).toBe(true);
    });

    it('keeps the words beside what was already typed', async () => {
        const wrapper = mount(QuestionCard, {
            attachTo: document.body,
            props: {
                number: 1,
                uid: 'q1',
                questionHtml: '',
                answerHtml: '<p>I went to the market.</p>',
                feedbackHtml: '',
                feedback: emptyFeedbackValues(),
                canTranscribe: true,
            },
        });

        wrapper
            .getComponent(AnswerRecorder)
            .vm.$emit('transcript', 'They had no lemons.');
        await nextTick();

        expect(wrapper.emitted('update:answerHtml')?.at(-1)).toEqual([
            '<p>I went to the market.</p><p>They had no lemons.</p>',
        ]);
    });

    it('escapes what the model returned before it is kept', async () => {
        const wrapper = mount(QuestionCard, {
            attachTo: document.body,
            props: {
                number: 1,
                uid: 'q1',
                questionHtml: '',
                answerHtml: '',
                feedbackHtml: '',
                feedback: emptyFeedbackValues(),
                canTranscribe: true,
            },
        });

        const recorder = wrapper
            .findAllComponents(AnswerRecorder)
            .find(() => true)!;

        recorder.vm.$emit('transcript', '<img src=x onerror=alert(1)>');
        await nextTick();

        const [html] = wrapper.emitted('update:answerHtml')?.at(-1) ?? [];

        expect(html).not.toContain('<img');
        expect(html).toContain('&lt;img');
    });
});

describe('reading the card back', () => {
    afterEach(() => {
        setSpeech(null);
        document.body.innerHTML = '';
    });

    it('speaks this card’s question from the button beside its own field', async () => {
        const spoken: SpeechRequest[] = [];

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
            speak: (request: SpeechRequest): void => {
                spoken.push(request);
            },
            pause: (): void => {},
            resume: (): void => {},
            stop: (): void => {},
            subscribe: () => () => {},
        });

        mount(QuestionCard, {
            attachTo: document.body,
            props: {
                number: 1,
                uid: 'q1',
                questionHtml: '<p>Question?</p>',
                answerHtml: '<p>Answer.</p>',
                feedbackHtml: '',
                feedback: emptyFeedbackValues(),
            },
        });
        await nextTick();
        await flushPromises();

        document.body
            .querySelector<HTMLButtonElement>(
                'button[aria-label="Read the tutor\'s question aloud"]',
            )
            ?.click();

        expect(spoken.map((part) => part.text)).toEqual(['Question?']);
    });

    it('speaks this card’s overall feedback from the button beside its own field', async () => {
        const spoken: SpeechRequest[] = [];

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
            speak: (request: SpeechRequest): void => {
                spoken.push(request);
            },
            pause: (): void => {},
            resume: (): void => {},
            stop: (): void => {},
            subscribe: () => () => {},
        });

        mount(QuestionCard, {
            attachTo: document.body,
            props: {
                number: 1,
                uid: 'q1',
                questionHtml: '<p>Question?</p>',
                answerHtml: '<p>Answer.</p>',
                feedbackHtml: '<p>Good effort overall.</p>',
                feedback: emptyFeedbackValues(),
            },
        });
        await nextTick();
        await flushPromises();

        document.body
            .querySelector<HTMLButtonElement>(
                'button[aria-label="Read the overall feedback aloud"]',
            )
            ?.click();

        expect(spoken.map((part) => part.text)).toEqual([
            'Good effort overall.',
        ]);
    });

    it('speaks this card’s answer from the button beside its own field', async () => {
        const spoken: SpeechRequest[] = [];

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
            speak: (request: SpeechRequest): void => {
                spoken.push(request);
            },
            pause: (): void => {},
            resume: (): void => {},
            stop: (): void => {},
            subscribe: () => () => {},
        });

        const wrapper = mountCard();

        // The answer field appears once the editor has mounted, and the button
        // reads whatever is in it at the moment the learner presses.
        await nextTick();
        await flushPromises();

        await wrapper
            .get('button[aria-label="Read my answer aloud"]')
            .trigger('click');

        // The words come from the answer on this card, not from another field.
        expect(spoken.map((part) => part.text)).toEqual(['Answer.']);
    });
});

describe('the marking the AI wrote', () => {
    const filled: FeedbackValues = {
        ...emptyFeedbackValues(),
        mistake: [
            {
                id: 'row-1',
                text: 'I go yesterday',
                correction_html: 'I went yesterday',
                reason: 'Past tense',
            },
        ],
    };

    const lockTarget = (): Promise<AiLockTarget> =>
        Promise.resolve({ sessionId: 7, questionId: 41 });

    const turns: AiTurnContext[] = [
        { question: 'Table for one?', answer: 'Yes please.' },
    ];

    it('offers a Premium learner the marking of this answer', () => {
        const wrapper = mountCard(emptyFeedbackValues(), {
            ai: premium,
            topic: 'Ordering at a restaurant',
            turns,
            lockTarget,
        });

        const panel = wrapper.findComponent(AiFeedbackPanel);

        expect(panel.exists()).toBe(true);
        expect(panel.props('questionText')).toContain('Question?');
        expect(panel.props('answerText')).toContain('Answer.');
        expect(panel.props('turns')).toEqual(turns);

        wrapper.unmount();
    });

    it('hands the boxes the AI wrote up to the page', () => {
        const wrapper = mountCard(emptyFeedbackValues(), {
            ai: premium,
            lockTarget,
        });

        wrapper.findComponent(AiFeedbackPanel).vm.$emit('filled', filled);

        expect(wrapper.emitted('autofilled')?.[0]?.[0]).toEqual(filled);

        wrapper.unmount();
    });

    it('locks all five boxes with the card', () => {
        const wrapper = mountCard(emptyFeedbackValues(), {
            ai: premium,
            aiLocked: true,
            lockTarget,
        });

        expect(
            wrapper
                .findAllComponents(FeedbackBox)
                .every((box) => box.props('locked') === true),
        ).toBe(true);

        wrapper.unmount();
    });

    it('locks the AI question and overall feedback, but keeps the answer editable', () => {
        const wrapper = mountCard(emptyFeedbackValues(), {
            ai: premium,
            aiLocked: true,
            lockTarget,
        });

        const editor = (label: string) =>
            wrapper
                .findAllComponents(RichTextEditor)
                .find((candidate) => candidate.props('label') === label);

        expect(editor("Tutor's question")?.props('locked')).toBe(true);
        expect(editor('Overall feedback')?.props('locked')).toBe(true);
        expect(editor('My answer')?.props('locked')).toBe(false);

        wrapper.unmount();
    });

    it('reports the lock the learner was warned about', () => {
        const wrapper = mountCard(emptyFeedbackValues(), {
            ai: premium,
            aiLocked: true,
            lockTarget,
        });

        wrapper.findComponent(AiFeedbackPanel).vm.$emit('lock', false);

        expect(wrapper.emitted('aiLock')).toEqual([[false]]);

        wrapper.unmount();
    });

    it('offers nothing to a learner the page has not put in AI Mode', () => {
        const wrapper = mountCard();

        expect(wrapper.findComponent(AiFeedbackPanel).exists()).toBe(false);
        expect(
            wrapper
                .findAllComponents(FeedbackBox)
                .every((box) => box.props('locked') === false),
        ).toBe(true);

        wrapper.unmount();
    });
});
