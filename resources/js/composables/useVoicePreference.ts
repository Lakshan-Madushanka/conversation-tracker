import { readonly, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { normalizeSpeechRate, type SpeechRate } from '@/lib/speech/rates';
import { update } from '@/routes/settings/readAloud';

/**
 * The two read-aloud choices shared by every screen.
 *
 * Settings and the compact popup beside each play button read and write the
 * same refs, so a change in one place shows up everywhere. Saving is
 * optimistic and only the two preference values are sent; a failed save puts
 * the previous choice back.
 */
export interface ReadAloudPreferencePayload {
    voice_id: string | null;
    rate: number;
}

const voiceId = ref<string | null>(null);
const rate = ref<SpeechRate>(normalizeSpeechRate(undefined));
const saving = ref(false);

function apply(payload: ReadAloudPreferencePayload | null | undefined): void {
    if (!payload) {
        return;
    }

    voiceId.value =
        typeof payload.voice_id === 'string' && payload.voice_id !== ''
            ? payload.voice_id
            : null;
    rate.value = normalizeSpeechRate(payload.rate);
}

function persist(nextVoiceId: string | null, nextRate: SpeechRate): void {
    const previousVoiceId = voiceId.value;
    const previousRate = rate.value;

    voiceId.value = nextVoiceId;
    rate.value = nextRate;
    saving.value = true;

    router.patch(
        update.url(),
        { voice_id: nextVoiceId, rate: nextRate },
        {
            preserveScroll: true,
            preserveState: true,
            onError: () => {
                voiceId.value = previousVoiceId;
                rate.value = previousRate;
                toast.error('We could not save your reading preference', {
                    description:
                        'Try again, and your previous voice and speed still apply.',
                });
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}

export function useVoicePreference() {
    function sync(
        payload: ReadAloudPreferencePayload | null | undefined,
    ): void {
        apply(payload);
    }

    function setVoice(nextVoiceId: string | null): void {
        if (nextVoiceId === voiceId.value) {
            return;
        }

        persist(nextVoiceId, rate.value);
    }

    function setRate(nextRate: number): void {
        const normalized = normalizeSpeechRate(nextRate);

        if (normalized === rate.value) {
            return;
        }

        persist(voiceId.value, normalized);
    }

    return {
        voiceId: readonly(voiceId),
        rate: readonly(rate),
        saving: readonly(saving),
        sync,
        setVoice,
        setRate,
    };
}

/** Put the shared store back to its defaults between tests. */
export function resetVoicePreference(): void {
    voiceId.value = null;
    rate.value = normalizeSpeechRate(undefined);
    saving.value = false;
}
