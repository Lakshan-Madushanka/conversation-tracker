import { nextTick } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import QuestionCard from '@/components/QuestionCard.vue';
import Create from '@/pages/sessions/Create.vue';
import type {
    AiModeConfig,
    PracticeQuestionData,
    PracticeSessionData,
} from '@/types';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', render: () => null },
    usePage: () => ({
        props: {
            auth: { user: null },
            credit_balance: null,
        },
    }),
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

function validQuestion(questionHtml = 'How was your flight?') {
    return {
        question_html: questionHtml,
        answer_html: 'It was good but little delayed.',
        feedback_html: 'Clear answer.',
        feedback: {
            mistake: [],
            vocabulary: [],
            phrase: [],
            grammar_note: [],
            natural_version: 'It was good, just a little delayed.',
        },
    };
}

function payload(
    questions = [validQuestion()],
    topic = 'Airport check-in',
): string {
    return JSON.stringify({ topic, topic_tag: 'new', questions });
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

function element<T extends HTMLElement = HTMLElement>(selector: string): T {
    const found = document.querySelector<T>(selector);

    if (!found) {
        throw new Error(`Missing element ${selector}`);
    }

    return found;
}

async function pasteJson(value: string): Promise<void> {
    const textarea = element<HTMLTextAreaElement>('[data-parse-json-textarea]');
    textarea.value = value;
    textarea.dispatchEvent(new Event('input', { bubbles: true }));
    await flushPromises();
}

async function submitJson(value: string): Promise<void> {
    await pasteJson(value);
    element('[data-parse-json-submit]').click();
    await flushPromises();
    await nextTick();
}

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
    window.history.replaceState(null, '', '/');
    vi.restoreAllMocks();
});

describe('Parse from JSON', () => {
    it('offers nothing outside Premium', async () => {
        const wrapper = await mountCreate({
            ai: config({ blocker: 'premium_required' }),
        });

        expect(wrapper.find('[data-parse-json-toggle]').exists()).toBe(false);
        expect(wrapper.find('[data-parse-question-json]').exists()).toBe(false);
    });

    it('imports questions and fills an empty topic from a session export', async () => {
        const wrapper = await mountCreate();

        expect(wrapper.find('[data-parse-json-toggle]').exists()).toBe(true);

        wrapper
            .get('[data-parse-json-toggle]')
            .element.dispatchEvent(new Event('click'));
        await flushPromises();

        await submitJson(
            payload([
                validQuestion('How was your flight?'),
                validQuestion('Where did you stay?'),
            ]),
        );

        const cards = wrapper.findAllComponents(QuestionCard);
        expect(cards).toHaveLength(2);
        expect(cards[0]?.props('questionHtml')).toBe(
            '<p>How was your flight?</p>',
        );
        expect(cards[1]?.props('questionHtml')).toBe(
            '<p>Where did you stay?</p>',
        );
        expect((wrapper.get('#topic').element as HTMLInputElement).value).toBe(
            'Airport check-in',
        );
    });

    it('skips questions whose words already exist in the session', async () => {
        const wrapper = await mountCreate({
            session: savedSession({
                topic: { id: 1, name: 'Airport check-in' },
                questions: [
                    question({ question_html: '<p>How was your flight?</p>' }),
                ],
            }),
        });

        wrapper
            .get('[data-parse-json-toggle]')
            .element.dispatchEvent(new Event('click'));
        await flushPromises();

        await submitJson(
            payload([
                validQuestion('how was your  flight?'),
                validQuestion('Where did you stay?'),
            ]),
        );

        const cards = wrapper.findAllComponents(QuestionCard);
        expect(cards).toHaveLength(2);
        expect(cards[1]?.props('questionHtml')).toBe(
            '<p>Where did you stay?</p>',
        );
    });

    it('aborts when the session topic differs from the JSON topic', async () => {
        const wrapper = await mountCreate({
            session: savedSession({
                topic: { id: 1, name: 'Hotel booking' },
                questions: [],
            }),
        });

        wrapper
            .get('[data-parse-json-toggle]')
            .element.dispatchEvent(new Event('click'));
        await flushPromises();

        await submitJson(payload());

        expect(element('[data-parse-json-error]').textContent).toContain(
            'Hotel booking',
        );
        expect(wrapper.findAllComponents(QuestionCard)).toHaveLength(1);
        expect(
            wrapper.findAllComponents(QuestionCard)[0]?.props('questionHtml'),
        ).toBe('');
    });

    it('shows the parse button only on empty question cards and fills that card', async () => {
        const wrapper = await mountCreate({
            session: savedSession({
                questions: [
                    question(),
                    question({
                        id: 12,
                        position: 2,
                        question_html: '',
                        answer_html: '',
                        feedback: {},
                    }),
                ],
            }),
        });

        wrapper
            .get('button[aria-label="Expand question 1"]')
            .element.dispatchEvent(new Event('click'));
        wrapper
            .get('button[aria-label="Expand question 2"]')
            .element.dispatchEvent(new Event('click'));
        await flushPromises();

        const buttons = wrapper.findAll('[data-parse-question-json]');
        expect(buttons).toHaveLength(1);

        buttons[0]!.element.dispatchEvent(new Event('click'));
        await flushPromises();

        await submitJson(JSON.stringify(validQuestion('Where did you stay?')));

        const cards = wrapper.findAllComponents(QuestionCard);
        expect(cards[0]?.props('questionHtml')).toBe(
            '<p>What would you like to start with?</p>',
        );
        expect(cards[1]?.props('questionHtml')).toBe(
            '<p>Where did you stay?</p>',
        );
        expect(wrapper.find('[data-parse-question-json]').exists()).toBe(false);
    });

    it('parses one question from the guided question step and moves to review', async () => {
        window.history.replaceState(
            null,
            '',
            '/?guided=1&question=0&step=question',
        );

        const wrapper = await mountCreate({
            session: savedSession({ questions: [] }),
        });

        expect(wrapper.find('[data-guided-parse-json-toggle]').exists()).toBe(
            true,
        );

        wrapper
            .get('[data-guided-parse-json-toggle]')
            .element.dispatchEvent(new Event('click'));
        await flushPromises();

        await submitJson(JSON.stringify(validQuestion('Guided question?')));

        expect(wrapper.text()).toContain('Review question 1');
        expect(wrapper.text()).toContain('Guided question?');
    });
});
