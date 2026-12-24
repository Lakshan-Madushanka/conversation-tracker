import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import ParseJsonQuestionsDialog from '@/components/ParseJsonQuestionsDialog.vue';
import type { QuestionJsonImportResult } from '@/lib/ai-session-template';

function validQuestion(overrides: Record<string, unknown> = {}) {
    return {
        question_html: 'How was your flight?',
        answer_html: 'It was good but little delayed.',
        feedback_html: 'Clear answer. Add the article "a" before "little".',
        feedback: {
            mistake: [],
            vocabulary: [],
            phrase: [],
            grammar_note: [],
            natural_version: 'It was good, just a little delayed.',
        },
        ...overrides,
    };
}

function exportPayload(questions = [validQuestion()]) {
    return {
        topic: 'Airport check-in',
        topic_tag: 'new',
        questions,
    };
}

let mounted: VueWrapper | undefined;

async function mountDialog(
    props: {
        open?: boolean;
        uid?: string;
        mode?: 'many' | 'single';
        existingQuestionHtmls?: readonly string[];
        currentTopic?: string;
    } = {},
) {
    mounted = mount(ParseJsonQuestionsDialog, {
        attachTo: document.body,
        props: {
            open: true,
            uid: 'session',
            ...props,
        },
    });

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

function control<T extends HTMLElement = HTMLElement>(
    selector: string,
): T | null {
    return document.querySelector<T>(selector);
}

async function click(selector: string): Promise<void> {
    element(selector).click();
    await flushPromises();
}

async function pasteJson(value: string): Promise<void> {
    const textarea = element<HTMLTextAreaElement>('[data-parse-json-textarea]');
    textarea.value = value;
    textarea.dispatchEvent(new Event('input', { bubbles: true }));
    await flushPromises();
}

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
    vi.restoreAllMocks();
});

describe('ParseJsonQuestionsDialog', () => {
    it('clears pasted and uploaded content when the dialog closes', async () => {
        const wrapper = await mountDialog();
        const file = new File(
            [JSON.stringify(exportPayload())],
            'export.json',
            {
                type: 'application/json',
            },
        );
        const input = element<HTMLInputElement>(
            '[data-parse-json-upload-input]',
        );

        Object.defineProperty(input, 'files', {
            value: [file],
            configurable: true,
        });
        input.dispatchEvent(new Event('change', { bubbles: true }));
        await flushPromises();

        expect(
            element<HTMLTextAreaElement>('[data-parse-json-textarea]').value,
        ).not.toBe('');
        expect(control('[data-parse-json-upload-status]')).not.toBeNull();

        await wrapper.setProps({ open: false });
        await flushPromises();
        await wrapper.setProps({ open: true });
        await flushPromises();

        expect(
            element<HTMLTextAreaElement>('[data-parse-json-textarea]').value,
        ).toBe('');
        expect(control('[data-parse-json-upload-status]')).toBeNull();
        expect(
            element<HTMLButtonElement>('[data-parse-json-submit]').disabled,
        ).toBe(true);
    });

    it('keeps Parse JSON disabled until the field has content', async () => {
        await mountDialog();

        expect(
            element<HTMLButtonElement>('[data-parse-json-submit]').disabled,
        ).toBe(true);

        await pasteJson('   ');
        expect(
            element<HTMLButtonElement>('[data-parse-json-submit]').disabled,
        ).toBe(true);

        await pasteJson('{}');
        expect(
            element<HTMLButtonElement>('[data-parse-json-submit]').disabled,
        ).toBe(false);
    });

    it('keeps the JSON input and expected format in collapsibles', async () => {
        await mountDialog();

        expect(control('[data-parse-json-textarea]')).not.toBeNull();
        expect(control('[data-parse-json-format]')).toBeNull();

        await click('[data-parse-json-input-toggle]');
        expect(control('[data-parse-json-textarea]')).toBeNull();

        await click('[data-parse-json-format-toggle]');
        const format = element('[data-parse-json-format]').textContent ?? '';
        expect(format).toContain('"topic"');
        expect(format).toContain('"questions"');
    });

    it('loads an uploaded JSON file and parses it', async () => {
        const wrapper = await mountDialog();
        const file = new File(
            [JSON.stringify(exportPayload())],
            'export.json',
            {
                type: 'application/json',
            },
        );
        const input = element<HTMLInputElement>(
            '[data-parse-json-upload-input]',
        );

        Object.defineProperty(input, 'files', {
            value: [file],
            configurable: true,
        });
        input.dispatchEvent(new Event('change', { bubbles: true }));
        await flushPromises();

        expect(
            element('[data-parse-json-upload-status]').textContent,
        ).toContain('export.json');

        await click('[data-parse-json-submit]');

        expect(wrapper.emitted('apply')).toHaveLength(1);
        expect(wrapper.emitted('update:open')).toEqual([[false]]);
    });

    it('emits new questions, topic update, and skipped duplicate count', async () => {
        const existing = validQuestion({
            question_html: 'How was your flight?',
        });
        const fresh = validQuestion({
            question_html: 'Did you enjoy the trip?',
        });
        const wrapper = await mountDialog({
            existingQuestionHtmls: ['<p>How was your flight?</p>'],
        });

        await pasteJson(
            JSON.stringify(exportPayload([existing, fresh, fresh])),
        );
        await click('[data-parse-json-submit]');

        const emitted = wrapper.emitted('apply') as
            | QuestionJsonImportResult[][]
            | undefined;
        expect(emitted).toHaveLength(1);
        expect(emitted![0]![0]?.items).toHaveLength(1);
        expect(emitted![0]![0]?.items[0]?.question_html).toBe(
            '<p>Did you enjoy the trip?</p>',
        );
        expect(emitted![0]![0]?.skippedDuplicates).toBe(2);
        expect(emitted![0]![0]?.topicUpdate).toEqual({
            topic: 'Airport check-in',
            tag: 'new',
        });
        expect(wrapper.emitted('update:open')).toEqual([[false]]);
    });

    it('shows an inline error and keeps the dialog open when every question exists', async () => {
        const wrapper = await mountDialog({
            existingQuestionHtmls: ['<p>How was your flight?</p>'],
        });

        await pasteJson(JSON.stringify(exportPayload()));
        await click('[data-parse-json-submit]');

        expect(wrapper.emitted('apply')).toBeUndefined();
        expect(element('[data-parse-json-error]').textContent).toContain(
            'already exists',
        );
    });

    it('accepts a bare question object in single mode', async () => {
        const wrapper = await mountDialog({
            uid: 'q1',
            mode: 'single',
        });

        await pasteJson(JSON.stringify(validQuestion()));
        await click('[data-parse-json-submit]');

        const emitted = wrapper.emitted('apply') as
            | QuestionJsonImportResult[][]
            | undefined;
        expect(emitted).toHaveLength(1);
        expect(emitted![0]![0]?.items[0]?.question_html).toBe(
            '<p>How was your flight?</p>',
        );
        expect(emitted![0]![0]?.topicUpdate).toBeUndefined();
        expect(wrapper.emitted('update:open')).toEqual([[false]]);
    });

    it('rejects more than one question in single mode', async () => {
        const wrapper = await mountDialog({ uid: 'q1', mode: 'single' });

        await pasteJson(
            JSON.stringify(
                exportPayload([
                    validQuestion(),
                    validQuestion({ question_html: 'What else?' }),
                ]),
            ),
        );
        await click('[data-parse-json-submit]');

        expect(wrapper.emitted('apply')).toBeUndefined();
        expect(element('[data-parse-json-error]').textContent).toContain(
            'exactly one question',
        );
    });

    it('rejects a duplicate in single mode with an inline error', async () => {
        const wrapper = await mountDialog({
            uid: 'q1',
            mode: 'single',
            existingQuestionHtmls: ['<p>How was your flight?</p>'],
        });

        await pasteJson(JSON.stringify(validQuestion()));
        await click('[data-parse-json-submit]');

        expect(wrapper.emitted('apply')).toBeUndefined();
        expect(element('[data-parse-json-error]').textContent).toContain(
            'already exists',
        );
    });

    it('aborts when the session topic differs from the JSON topic', async () => {
        const wrapper = await mountDialog({ currentTopic: 'Hotel booking' });

        await pasteJson(JSON.stringify(exportPayload()));
        await click('[data-parse-json-submit]');

        expect(wrapper.emitted('apply')).toBeUndefined();
        expect(element('[data-parse-json-error]').textContent).toContain(
            'Hotel booking',
        );
        expect(element('[data-parse-json-error]').textContent).toContain(
            'Airport check-in',
        );
    });

    it('fills an empty topic when parsing one question from a wrapper', async () => {
        const wrapper = await mountDialog({
            uid: 'q1',
            mode: 'single',
            currentTopic: '',
        });

        await pasteJson(JSON.stringify(exportPayload()));
        await click('[data-parse-json-submit]');

        const emitted = wrapper.emitted('apply') as
            | QuestionJsonImportResult[][]
            | undefined;
        expect(emitted![0]![0]?.topicUpdate).toEqual({
            topic: 'Airport check-in',
            tag: 'new',
        });
    });
});
