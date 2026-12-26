import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import AiAssistedCreationPanel from '@/components/AiAssistedCreationPanel.vue';

function validQuestion() {
    return {
        question_html: 'How was your flight?',
        answer_html: 'It was good but little delayed.',
        feedback_html: 'Clear answer. Add the article "a" before "little".',
        feedback: {
            mistake: [
                {
                    text: 'little delayed',
                    correction_html: 'a little delayed',
                    reason: 'Use "a little" to mean slightly.',
                },
            ],
            vocabulary: [
                {
                    text: 'delayed',
                    meaning: 'Late or postponed.',
                    example_html: 'My flight was delayed by an hour.',
                },
            ],
            phrase: [],
            grammar_note: [],
            natural_version: 'It was good, just a little delayed.',
        },
    };
}

function validExportPayload(questions = [validQuestion()]) {
    return {
        topic: 'Airport check-in',
        topic_tag: 'corrected',
        questions,
    };
}

const validResponseJson = JSON.stringify(validExportPayload());

let mounted: VueWrapper | undefined;

async function mountDialog(
    props: {
        open?: boolean;
        uid?: string;
    } = {},
) {
    mounted = mount(AiAssistedCreationPanel, {
        attachTo: document.body,
        props: {
            open: true,
            uid: 'q1',
            ...props,
        },
    });

    await flushPromises();

    return mounted;
}

/** Dialog content is teleported to the body, so controls are read from there. */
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

async function openResponseField(): Promise<void> {
    if (control('[data-ai-response-textarea]') === null) {
        await click('[data-ai-response-toggle]');
    }
}

async function pasteResponse(value: string): Promise<void> {
    await openResponseField();
    const textarea = element<HTMLTextAreaElement>(
        '[data-ai-response-textarea]',
    );
    textarea.dispatchEvent(new Event('paste', { bubbles: true }));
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

describe('AiAssistedCreationPanel', () => {
    it('generates and copies the prompt to the clipboard with success feedback', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', {
            value: { writeText },
            configurable: true,
        });

        await mountDialog();

        await click('[data-ai-generate-prompt]');

        expect(writeText).toHaveBeenCalledTimes(1);
        // Collapsed by default so the full prompt does not clutter the dialog.
        expect(control('[data-ai-prompt-textarea]')).toBeNull();
        expect(element('[data-ai-copy-status]').textContent).toContain(
            'copied to your clipboard',
        );

        await click('[data-ai-prompt-toggle]');

        const promptText = element<HTMLTextAreaElement>(
            '[data-ai-prompt-textarea]',
        ).value;
        expect(promptText).toContain(
            'English Conversation Tutor — Interactive Role-Play',
        );
        expect(promptText).toContain('STEP 0 — Ask for a Role-Play Topic');
        expect(promptText).toContain('"topic_tag"');
        expect(promptText).toContain('"questions"');
    });

    it('auto-expands prompt and shows manual-copy fallback feedback when clipboard copy fails', async () => {
        const writeText = vi
            .fn()
            .mockRejectedValue(new Error('Permission denied'));
        Object.defineProperty(navigator, 'clipboard', {
            value: { writeText },
            configurable: true,
        });

        await mountDialog();

        await click('[data-ai-generate-prompt]');

        expect(
            element<HTMLTextAreaElement>('[data-ai-prompt-textarea]').value,
        ).toContain('English Conversation Tutor — Interactive Role-Play');
        expect(element('[data-ai-copy-status]').textContent).toContain(
            'copy it manually',
        );
    });

    it('collapses long pasted responses and lets the user show them again', async () => {
        await mountDialog();

        expect(control('[data-ai-response-textarea]')).not.toBeNull();
        expect(control('[data-ai-response-toggle]')).toBeNull();

        await pasteResponse('{}');
        expect(control('[data-ai-response-textarea]')).not.toBeNull();
        expect(control('[data-ai-response-toggle]')).toBeNull();

        await pasteResponse(validResponseJson);
        expect(control('[data-ai-response-textarea]')).toBeNull();
        expect(element('[data-ai-response-summary]').textContent).toContain(
            `Response ready — ${validResponseJson.length} characters`,
        );

        await click('[data-ai-response-toggle]');
        expect(
            element<HTMLTextAreaElement>('[data-ai-response-textarea]').value,
        ).toBe(validResponseJson);
    });

    it('clears a collapsed long response from the summary', async () => {
        await mountDialog();

        await pasteResponse(validResponseJson);
        expect(control('[data-ai-response-summary]')).not.toBeNull();

        await click('[data-ai-response-clear]');

        expect(control('[data-ai-response-summary]')).toBeNull();
        expect(
            element<HTMLTextAreaElement>('[data-ai-response-textarea]').value,
        ).toBe('');
        expect(
            element<HTMLButtonElement>('[data-ai-generate-fields]').disabled,
        ).toBe(true);
    });

    it('keeps Generate Fields disabled until response textarea has non-empty content', async () => {
        await mountDialog();

        const button = element<HTMLButtonElement>('[data-ai-generate-fields]');
        expect(button.disabled).toBe(true);

        await pasteResponse('   ');
        expect(
            element<HTMLButtonElement>('[data-ai-generate-fields]').disabled,
        ).toBe(true);

        await pasteResponse('{}');
        expect(
            element<HTMLButtonElement>('[data-ai-generate-fields]').disabled,
        ).toBe(false);
    });

    it('shows a validation error and does not emit apply for invalid responses', async () => {
        const wrapper = await mountDialog();

        await pasteResponse('{bad json');
        await click('[data-ai-generate-fields]');

        expect(wrapper.emitted('apply')).toBeUndefined();
        expect(element('[data-ai-response-error]').textContent).toContain(
            'Invalid JSON',
        );
    });

    it('emits mapped question fields and closes the dialog when valid JSON is pasted', async () => {
        const wrapper = await mountDialog();

        await pasteResponse(validResponseJson);
        await click('[data-ai-generate-fields]');

        const emitted = wrapper.emitted('apply');
        expect(emitted).toHaveLength(1);
        const fields = emitted![0]![0] as Record<string, unknown>;
        expect(fields.question_html).toBe('<p>How was your flight?</p>');
        expect(fields.answer_html).toBe(
            '<p>It was good but little delayed.</p>',
        );
        expect(emitted![0]![1]).toEqual({
            topic: 'Airport check-in',
            tag: 'corrected',
        });
        expect(wrapper.emitted('update:open')).toEqual([[false]]);
    });

    it('loads an uploaded JSON file into the response field and applies it', async () => {
        const wrapper = await mountDialog();
        const file = new File([validResponseJson], 'question-1.json', {
            type: 'application/json',
        });

        const input = element<HTMLInputElement>('[data-ai-upload-input]');
        Object.defineProperty(input, 'files', {
            value: [file],
            configurable: true,
        });

        input.dispatchEvent(new Event('change', { bubbles: true }));
        await flushPromises();

        expect(element('[data-ai-upload-status]').textContent).toContain(
            'question-1.json',
        );
        await openResponseField();
        expect(
            element<HTMLTextAreaElement>('[data-ai-response-textarea]').value,
        ).toBe(validResponseJson);

        await click('[data-ai-generate-fields]');

        const emitted = wrapper.emitted('apply');
        expect(emitted).toHaveLength(1);
        expect((emitted![0]![0] as Record<string, unknown>).question_html).toBe(
            '<p>How was your flight?</p>',
        );
    });

    it('emits applyMany for a cumulative conversation file with multiple questions', async () => {
        const second = validQuestion();
        second.question_html = 'Did you enjoy the destination?';
        const wrapper = await mountDialog();

        await pasteResponse(
            JSON.stringify(validExportPayload([validQuestion(), second])),
        );
        await click('[data-ai-generate-fields]');

        const emittedMany = wrapper.emitted('applyMany');
        expect(emittedMany).toHaveLength(1);
        const items = emittedMany![0]![0] as Array<Record<string, unknown>>;
        expect(items).toHaveLength(2);
        expect(items[0]?.question_html).toBe('<p>How was your flight?</p>');
        expect(items[1]?.question_html).toBe(
            '<p>Did you enjoy the destination?</p>',
        );
        expect(wrapper.emitted('update:open')).toEqual([[false]]);
    });

    it('rejects the previous flat question format and does not emit apply', async () => {
        const wrapper = await mountDialog();

        await pasteResponse(JSON.stringify(validQuestion()));
        await click('[data-ai-generate-fields]');

        expect(wrapper.emitted('apply')).toBeUndefined();
        expect(wrapper.emitted('applyMany')).toBeUndefined();
        expect(element('[data-ai-response-error]').textContent).toContain(
            'Unexpected field "question_html".',
        );
    });

    it('forwards topicUpdate when the AI response includes a topic and tag', async () => {
        const wrapper = await mountDialog();
        const payload = JSON.stringify({
            ...validExportPayload(),
            topic: 'At the airport check-in',
        });

        await pasteResponse(payload);
        await click('[data-ai-generate-fields]');

        const emitted = wrapper.emitted('apply');
        expect(emitted).toHaveLength(1);
        expect(emitted![0]![1]).toEqual({
            topic: 'At the airport check-in',
            tag: 'corrected',
        });
    });
});
