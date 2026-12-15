import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import TopicSuggestDialog from '@/components/TopicSuggestDialog.vue';
import { AiModeError, suggestTopics } from '@/lib/ai-mode';

/**
 * The popup that turns a paid call into topics the learner can pick up.
 *
 * What is asked, what comes back, and what it cost all belong to the server; these
 * tests hold the popup to saying them honestly — the chosen words handed back to the
 * topic field, the credit cost stated where it was spent, and a refusal shown in the
 * server's own sentence rather than as an empty list that looks like a bug.
 */

const asked = vi.mocked(suggestTopics);

vi.mock('@/lib/ai-mode', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/ai-mode')>()),
    suggestTopics: vi.fn(),
}));

let mounted: VueWrapper | undefined;

async function open(topic = ''): Promise<VueWrapper> {
    mounted = mount(TopicSuggestDialog, {
        attachTo: document.body,
        props: { open: true, topic },
    });

    await flushPromises();

    return mounted;
}

function buttonWith(text: string): HTMLButtonElement | undefined {
    return [...document.querySelectorAll<HTMLButtonElement>('button')].find(
        (button) => (button.textContent ?? '').trim() === text,
    );
}

/** The popup is teleported to the body, so its words are read from there. */
function shown(): string {
    return document.body.textContent ?? '';
}

async function askAgain(): Promise<void> {
    document.querySelector<HTMLButtonElement>('#topic-ai-ask')?.click();
    await flushPromises();
    // The answer arrives in a microtask and the popup re-renders in the next
    // frame, so a bare flushPromises can read the popup before its own work.
    await new Promise((resolve) => setTimeout(resolve));
}

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
    asked.mockReset();
});

describe('the answer the learner chooses from', () => {
    it('hands the chosen topic back and closes', async () => {
        asked.mockResolvedValue({
            topics: ['Ordering coffee', 'A delayed train'],
            credits_used: '4',
            balance: '246.00000000',
        });

        const wrapper = await open();
        await askAgain();

        expect(shown()).toContain('Ordering coffee');

        buttonWith('Ordering coffee')?.click();
        await flushPromises();

        expect(wrapper.emitted('choose')?.at(-1)).toEqual(['Ordering coffee']);
        expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false]);
    });

    it('states what the call cost, because credits were spent', async () => {
        asked.mockResolvedValue({
            topics: ['Ordering coffee'],
            credits_used: '4',
            balance: '246.00000000',
        });

        await open();
        await askAgain();

        expect(shown()).toContain('4 credits used');
        expect(shown()).toContain('246.00000000 left');
    });

    it('asks about the topic already typed when the box was left blank', async () => {
        asked.mockResolvedValue({
            topics: ['Ordering coffee'],
            credits_used: '4',
            balance: '246.00000000',
        });

        await open('cafés');
        await askAgain();

        expect(asked).toHaveBeenCalledWith('cafés');
    });

    it('sends what the learner wrote instead', async () => {
        asked.mockResolvedValue({
            topics: ['Ordering coffee'],
            credits_used: '4',
            balance: '246.00000000',
        });

        await open('cafés');

        const box = document.querySelector<HTMLTextAreaElement>(
            '#topic-ai-description',
        );

        if (box === null) {
            throw new Error('The description box is not in the popup.');
        }

        box.value = 'job interviews';
        box.dispatchEvent(new Event('input', { bubbles: true }));
        await flushPromises();
        await askAgain();

        expect(asked).toHaveBeenCalledWith('job interviews');
    });
});

describe('a call that did not answer', () => {
    it('shows the server’s own sentence rather than an empty list', async () => {
        asked.mockRejectedValue(
            new AiModeError(
                'unusable_answer',
                'AI Mode did not say anything useful this time.',
            ),
        );

        await open();
        await askAgain();

        expect(shown()).toContain(
            'AI Mode did not say anything useful this time.',
        );
        expect(buttonWith('Ordering coffee')).toBeUndefined();
    });

    it('points an exhausted learner at the plans', async () => {
        asked.mockRejectedValue(
            new AiModeError(
                'credits_exhausted',
                'You are out of AI credits.',
                'http://localhost/plans',
            ),
        );

        await open();
        await askAgain();

        expect(shown()).toContain('You are out of AI credits.');
        expect(document.querySelector('a')?.getAttribute('href')).toBe(
            'http://localhost/plans',
        );
    });

    it('says so when nothing came back, instead of showing a blank popup', async () => {
        asked.mockResolvedValue({
            topics: [],
            credits_used: '4',
            balance: '246.00000000',
        });

        await open();
        await askAgain();

        expect(shown()).toContain('no new topic this time');
    });
});
