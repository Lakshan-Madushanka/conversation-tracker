import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vite-plus/test';
import SpeechHint from '@/components/SpeechHint.vue';
import { setSpeech } from '@/lib/speech';
import type { SpeechProvider } from '@/lib/speech';

function unsupportedSpeech(): SpeechProvider {
    return {
        isSupported: () => false,
        supportsWordBoundaries: () => false,
        voices: () => [],
        speak: () => {},
        pause: () => {},
        resume: () => {},
        stop: () => {},
        subscribe: () => () => {},
    };
}

afterEach(() => {
    setSpeech(null);
    document.body.innerHTML = '';
});

describe('the read-aloud hint', () => {
    it('stays out of the way when the page has nothing to read', async () => {
        setSpeech(unsupportedSpeech());

        const wrapper = mount(SpeechHint, {
            props: { hasContent: false },
        });
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toBe('');
    });

    it('explains why read-aloud is unavailable when there is text to read', async () => {
        setSpeech(unsupportedSpeech());

        const wrapper = mount(SpeechHint, {
            props: { hasContent: true },
        });
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain(
            'This browser cannot read text aloud.',
        );
    });
});
