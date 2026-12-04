import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    resetVoicePreference,
    useVoicePreference,
} from '@/composables/useVoicePreference';

interface PatchOptions {
    onError?: () => void;
    onFinish?: () => void;
}

const patches: { url: string; data: unknown }[] = [];
let lastOptions: PatchOptions | undefined;

vi.mock('vue-sonner', () => ({
    toast: { error: vi.fn() },
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: {
        patch: (url: string, data: unknown, options?: PatchOptions): void => {
            patches.push({ url, data });
            lastOptions = options;
        },
    },
}));

beforeEach(() => {
    patches.length = 0;
    lastOptions = undefined;
    resetVoicePreference();
});

describe('the shared read-aloud preference', () => {
    it('adopts the choice the server sent, ignoring a rate it does not offer', () => {
        const { sync, voiceId, rate } = useVoicePreference();

        sync({ voice_id: 'en-gb-international', rate: 1.25 });

        expect(voiceId.value).toBe('en-gb-international');
        expect(rate.value).toBe(1.25);

        sync({ voice_id: '', rate: 2 });

        expect(voiceId.value).toBeNull();
        expect(rate.value).toBe(1);
    });

    it('saves the chosen speed beside the current voice as one preference', () => {
        const { sync, setRate, rate } = useVoicePreference();

        sync({ voice_id: 'en-gb-international', rate: 1 });
        setRate(1.25);

        expect(rate.value).toBe(1.25);
        expect(patches).toHaveLength(1);
        expect(patches[0]?.data).toEqual({
            voice_id: 'en-gb-international',
            rate: 1.25,
        });
    });

    it('puts the previous choice back when the save fails', () => {
        const { sync, setRate, rate } = useVoicePreference();

        sync({ voice_id: 'en-gb-international', rate: 1 });
        setRate(1.25);
        lastOptions?.onError?.();

        expect(rate.value).toBe(1);
    });
});
