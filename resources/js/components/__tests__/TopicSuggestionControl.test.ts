import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vite-plus/test';
import TopicSuggestionControl from '@/components/TopicSuggestionControl.vue';
import type { AiModeConfig } from '@/types';

/**
 * What the topic field is allowed to offer.
 *
 * The page was rendered with the answer to that, decided by the server. Repeating
 * it here is not a shortcut: a learner without Premium must be shown nothing to
 * press, which is also what keeps the speech and avatar bundles from ever being
 * downloaded on their device. An exhausted balance is the one refusal worth
 * showing, because buying more credits is the learner's own next step.
 */

function config(feature: 'ready' | 'credits' | 'off'): AiModeConfig {
    const features: AiModeConfig['features'] =
        feature === 'ready'
            ? { topic_suggestion: { ready: true, reason: null } }
            : feature === 'credits'
              ? {
                    topic_suggestion: {
                        ready: false,
                        reason: 'credits_exhausted',
                    },
                }
              : {
                    topic_suggestion: {
                        ready: false,
                        reason: 'not_configured',
                    },
                };

    return {
        blocker: feature === 'credits' ? 'credits_exhausted' : null,
        features,
        plans_url: 'http://localhost/plans',
    };
}

let mounted: VueWrapper | undefined;

function renderWith(ai: AiModeConfig | undefined): VueWrapper {
    mounted = mount(TopicSuggestionControl, {
        attachTo: document.body,
        props: { ai, modelValue: 'cafés' },
    });

    return mounted;
}

function render(feature: 'ready' | 'credits' | 'off'): VueWrapper {
    return renderWith(config(feature));
}

function buttonWith(text: string): HTMLButtonElement | undefined {
    return [...document.querySelectorAll<HTMLButtonElement>('button')].find(
        (button) => (button.textContent ?? '').trim() === text,
    );
}

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
});

describe('what the topic field offers', () => {
    it('shows nothing when the page carries no AI readiness at all', () => {
        renderWith(undefined);

        expect(document.body.textContent ?? '').toBe('');
    });

    it('shows nothing to a learner whose Premium has ended', () => {
        renderWith({ ...config('ready'), blocker: 'premium_required' });

        expect(buttonWith('Suggest a topic')).toBeUndefined();
        expect(document.body.textContent ?? '').toBe('');
    });

    it('shows a disabled option until the admin configures the feature', () => {
        render('off');

        expect(buttonWith('Suggest a topic')?.disabled).toBe(true);
        expect(document.body.textContent).toContain(
            'Ask an administrator to configure this AI feature.',
        );
    });

    it('sends a learner out of credits to the plans instead of a dead button', () => {
        render('credits');

        expect(buttonWith('Suggest a topic')).toBeUndefined();

        const link = document.querySelector('a');

        expect(link?.getAttribute('href')).toBe('http://localhost/plans');
        expect(link?.textContent).toContain('out of AI credits');
    });

    it('opens the popup for a Premium learner the feature is ready for', async () => {
        render('ready');

        buttonWith('Suggest a topic')?.click();
        await flushPromises();

        expect(document.querySelector('#topic-ai-ask')).not.toBeNull();
    });
});
