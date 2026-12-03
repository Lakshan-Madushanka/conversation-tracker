import { flushPromises, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { Select } from '@/components/ui/select';
import {
    resetVoicePreference,
    useVoicePreference,
} from '@/composables/useVoicePreference';
import { setSpeech } from '@/lib/speech';
import type { SpeechProvider, SpeechVoice } from '@/lib/speech';
import Preferences from '@/pages/settings/Preferences.vue';

/** Every preference save the screen sends. */
const patches: { url: string; data: unknown }[] = [];

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', render: () => null },
    router: {
        patch: (url: string, data: unknown): void => {
            patches.push({ url, data });
        },
    },
}));

const INTERNATIONAL: SpeechVoice = {
    id: 'en-gb-international',
    name: 'English (International)',
    lang: 'en-GB',
    local: true,
    default: false,
};

const AMERICAN: SpeechVoice = {
    id: 'en-us-device',
    name: 'English (United States)',
    lang: 'en-US',
    local: true,
    default: true,
};

function fakeSpeech(
    options: { supported?: boolean; voices?: SpeechVoice[] } = {},
): SpeechProvider {
    const supported = options.supported ?? true;

    return {
        isSupported: () => supported,
        supportsWordBoundaries: () => true,
        voices: () => (supported ? (options.voices ?? [INTERNATIONAL]) : []),
        speak: vi.fn(),
        pause: vi.fn(),
        resume: vi.fn(),
        stop: vi.fn(),
        subscribe: () => () => {},
    };
}

let mounted: ReturnType<typeof mount>[] = [];

function mountPreferences(
    options: { supported?: boolean; voices?: SpeechVoice[] } = {},
) {
    setSpeech(fakeSpeech(options));

    const wrapper = mount(Preferences);
    mounted.push(wrapper);

    return wrapper;
}

beforeEach(() => {
    patches.length = 0;
    resetVoicePreference();
});

afterEach(() => {
    for (const wrapper of mounted) {
        wrapper.unmount();
    }

    mounted = [];
    setSpeech(null);
    resetVoicePreference();
});

describe('the reading voice preference', () => {
    it('preselects International English when the device offers it', () => {
        const wrapper = mountPreferences({
            voices: [AMERICAN, INTERNATIONAL],
        });

        const select = wrapper.findComponent(Select);

        expect(select.exists()).toBe(true);
        expect(select.props('modelValue')).toBe(INTERNATIONAL.id);
    });

    it('falls back with a plain notice when International is unavailable', () => {
        const wrapper = mountPreferences({ voices: [AMERICAN] });

        expect(wrapper.text()).toContain(
            'International English is not available on this device',
        );
        expect(wrapper.text()).toContain(AMERICAN.name);
    });

    it('shows no voice choice when the device offers one English voice', () => {
        const wrapper = mountPreferences({ voices: [AMERICAN] });

        expect(wrapper.find('#reading-voice').exists()).toBe(false);
        expect(wrapper.text()).toContain('nothing to choose');
    });

    it('explains plainly when playback is unavailable', () => {
        const wrapper = mountPreferences({ supported: false });

        expect(wrapper.text()).toContain(
            'This browser cannot read text aloud.',
        );
    });
});

describe('the reading speed preference', () => {
    it('offers the three speeds with normal selected by default', () => {
        const wrapper = mountPreferences();

        expect(wrapper.text()).toContain('0.75×');
        expect(wrapper.text()).toContain('1×');
        expect(wrapper.text()).toContain('1.25×');

        const selected = wrapper.get('button[aria-pressed="true"]');

        expect(selected.text()).toBe('1×');
    });

    it('saves a new speed as the only preference data', async () => {
        const wrapper = mountPreferences();
        const faster = wrapper
            .findAll('button')
            .find((button) => button.text() === '1.25×');

        expect(faster).toBeDefined();
        await faster?.trigger('click');

        expect(patches).toHaveLength(1);
        expect(patches[0]?.data).toEqual({ voice_id: null, rate: 1.25 });
        expect(useVoicePreference().rate.value).toBe(1.25);

        await flushPromises();

        expect(wrapper.get('button[aria-pressed="true"]').text()).toBe('1.25×');
    });
});
