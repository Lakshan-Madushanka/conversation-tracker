import { nextTick } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vite-plus/test';
import RichTextEditor from '@/components/RichTextEditor.vue';

/**
 * The field the learner is pointed at.
 *
 * Labels, read-aloud buttons and the editor's own focus handling all reach the text
 * through an id, and the guided steps reuse a single editor as the cards change. A
 * reused box that kept the id it opened with would have every one of those point at
 * a card the learner has moved away from.
 */

let mounted: VueWrapper | undefined;

async function render(props: {
    modelValue: string;
    label: string;
    id: string;
}): Promise<VueWrapper> {
    mounted = mount(RichTextEditor, { attachTo: document.body, props });

    await nextTick();
    await flushPromises();

    return mounted;
}

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
});

describe('a box reused across cards', () => {
    it('carries the id of the card it is now on', async () => {
        const wrapper = await render({
            modelValue: '<p>I want a soup.</p>',
            label: 'My answer',
            id: 'answer-q1',
        });

        expect(document.getElementById('answer-q1')?.textContent).toContain(
            'I want a soup.',
        );

        await wrapper.setProps({
            id: 'answer-q2',
            modelValue: '<p>I want tea.</p>',
        });
        await nextTick();
        await flushPromises();

        expect(document.getElementById('answer-q1')).toBeNull();
        expect(document.getElementById('answer-q2')?.textContent).toContain(
            'I want tea.',
        );
    });

    it('describes itself with the label of the card it is now on', async () => {
        const wrapper = await render({
            modelValue: '<p>Question?</p>',
            label: 'Tutor’s question',
            id: 'question-q1',
        });

        await wrapper.setProps({ label: 'Overall feedback' });
        await nextTick();
        await flushPromises();

        expect(
            document.getElementById('question-q1')?.getAttribute('aria-label'),
        ).toBe('Overall feedback');
    });
});
