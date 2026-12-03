import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import FeedbackBox from '@/components/FeedbackBox.vue';
import QuestionCard from '@/components/QuestionCard.vue';
import { emptyFeedbackValues, feedbackBoxes } from '@/lib/feedback';
import { setRecorder, type RecordingHandlers } from '@/lib/recording';
import { newVocabularyEntry } from '@/lib/vocabulary';

/** The card asks for the microphone only through this double. */
function fakeRecorderStarts() {
    const starts: { limit: number; handlers: RecordingHandlers }[] = [];

    setRecorder({
        isSupported: () => true,
        isSecureContext: () => true,
        hasMicrophone: () => true,
        isRecording: () => false,
        start: (limit, handlers) => {
            starts.push({ limit, handlers });
        },
        stop: () => {},
        permissionState: () => Promise.resolve('prompt'),
    });

    return starts;
}

/**
 * Each feedback box takes a whole row. That keeps the layout simple and means
 * a box with entries can never stretch or squeeze the boxes around it, which
 * a shared grid row used to do.
 */
function mountCard(feedback = emptyFeedbackValues()) {
    return mount(QuestionCard, {
        attachTo: document.body,
        props: {
            number: 1,
            uid: 'q1',
            questionHtml: '<p>Question?</p>',
            answerHtml: '<p>Answer.</p>',
            feedbackHtml: '',
            feedback,
        },
    });
}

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
