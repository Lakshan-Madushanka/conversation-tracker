import { flushPromises, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { toast } from 'vue-sonner';
import { Select } from '@/components/ui/select';
import {
    resetVoicePreference,
    useVoicePreference,
} from '@/composables/useVoicePreference';
import { setSpeech } from '@/lib/speech';
import type { SpeechProvider, SpeechVoice } from '@/lib/speech';
import Preferences from '@/pages/settings/Preferences.vue';

interface PatchOptions {
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
}

/** Every preference save the screen sends. */
const patches: { url: string; data: unknown; options?: PatchOptions }[] = [];
const inertiaState = vi.hoisted(() => ({
    pageProps: {} as Record<string, unknown>,
}));

vi.mock('vue-sonner', () => ({
    toast: {
        error: vi.fn(),
        success: vi.fn(),
    },
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', render: () => null },
    usePage: () => ({ props: inertiaState.pageProps }),
    router: {
        patch: (url: string, data: unknown, options?: PatchOptions): void => {
            patches.push({ url, data, options });
            options?.onFinish?.();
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
    inertiaState.pageProps = {};
    resetVoicePreference();
    vi.mocked(toast.error).mockClear();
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

describe('the daily reminder preference', () => {
    function withReminder(
        reminder: Partial<{
            enabled: boolean;
            time: string;
            days: number[];
            timezone: string;
        }> = {},
    ): void {
        inertiaState.pageProps = {
            reminder: {
                enabled: true,
                time: '18:30',
                days: [1, 3, 5],
                timezone: 'Asia/Colombo',
                ...reminder,
            },
        };
    }

    it('shows the saved switch, time and days', () => {
        withReminder();

        const wrapper = mountPreferences();
        const time = wrapper.get('#reminder-time');
        const dayButtons = wrapper.findAll(
            '[role="group"][aria-labelledby="reminder-days-label"] button',
        );

        expect(
            wrapper
                .get('button[aria-label="Remind me to review"]')
                .attributes('data-state'),
        ).toBe('checked');
        expect((time.element as HTMLInputElement).value).toBe('18:30');
        expect(time.attributes('disabled')).toBeUndefined();
        expect(dayButtons).toHaveLength(7);
        expect(
            dayButtons.map((button) => button.attributes('aria-label')),
        ).toEqual([
            'Monday',
            'Tuesday',
            'Wednesday',
            'Thursday',
            'Friday',
            'Saturday',
            'Sunday',
        ]);
        expect(
            dayButtons.map((button) => button.attributes('aria-pressed')),
        ).toEqual(['true', 'false', 'true', 'false', 'true', 'false', 'false']);
    });

    it('disables the time and day controls while reminders are off', () => {
        withReminder({ enabled: false });

        const wrapper = mountPreferences();

        expect(
            wrapper
                .get('button[aria-label="Remind me to review"]')
                .attributes('data-state'),
        ).toBe('unchecked');
        expect(
            wrapper.get('#reminder-time').attributes('disabled'),
        ).toBeDefined();

        for (const button of wrapper.findAll(
            '[role="group"][aria-labelledby="reminder-days-label"] button',
        )) {
            expect(button.attributes('disabled')).toBeDefined();
        }
    });

    it('turns reminders on and saves the current choices', async () => {
        withReminder({ enabled: false });

        const wrapper = mountPreferences();

        await wrapper
            .get('button[aria-label="Remind me to review"]')
            .trigger('click');
        await flushPromises();

        expect(patches).toHaveLength(1);
        expect(patches[0]?.url).toBe('/settings/reminders');
        expect(patches[0]?.data).toMatchObject({
            enabled: true,
            time: '18:30',
            days: [1, 3, 5],
        });
        const payload = patches[0]?.data as { timezone?: unknown } | undefined;
        expect(typeof payload?.timezone).toBe('string');

        patches[0]?.options?.onSuccess?.();
        await flushPromises();

        expect(wrapper.get('[role="status"]').text()).toBe('Saved');
    });

    it('saves a changed reminder time', async () => {
        withReminder();

        const wrapper = mountPreferences();
        const time = wrapper.get('#reminder-time');

        await time.setValue('19:45');
        await flushPromises();

        expect(patches).toHaveLength(1);
        expect(patches[0]?.data).toMatchObject({
            enabled: true,
            time: '19:45',
            days: [1, 3, 5],
        });
    });

    it('adds and removes a selected weekday', async () => {
        withReminder();

        const wrapper = mountPreferences();

        await wrapper.get('button[aria-label="Tuesday"]').trigger('click');
        await flushPromises();

        expect(patches[0]?.data).toMatchObject({
            days: [1, 2, 3, 5],
        });
        expect(
            wrapper
                .get('button[aria-label="Tuesday"]')
                .attributes('aria-pressed'),
        ).toBe('true');

        await wrapper.get('button[aria-label="Monday"]').trigger('click');
        await flushPromises();

        expect(patches[1]?.data).toMatchObject({
            days: [2, 3, 5],
        });
    });

    it('puts the previous choice back when saving fails', async () => {
        withReminder();

        const wrapper = mountPreferences();

        await wrapper.get('button[aria-label="Tuesday"]').trigger('click');
        await flushPromises();

        patches[0]?.options?.onError?.({
            days: 'Choose at least one day for your reminder.',
        });
        await flushPromises();

        expect(
            wrapper
                .get('button[aria-label="Tuesday"]')
                .attributes('aria-pressed'),
        ).toBe('false');
        expect(toast.error).toHaveBeenCalledWith(
            'We could not save your reminder settings',
            {
                description: 'Choose at least one day for your reminder.',
            },
        );
    });
});
