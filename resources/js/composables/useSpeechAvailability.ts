import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
    type SpeechVoice,
    englishVoices,
    getSpeech,
    hasVoiceChoice as voicesOfferChoice,
    resolveVoice,
} from '@/lib/speech';
import { useVoicePreference } from '@/composables/useVoicePreference';

/**
 * What read-aloud can do on this device right now.
 *
 * Support, the voice list and word-boundary support come from the playback
 * contract, so no screen has to know which provider is behind it. Voices can
 * arrive after the page loads, so the answer is refreshed when the provider
 * says they changed.
 */
export function useSpeechAvailability() {
    const speech = getSpeech();
    const { voiceId } = useVoicePreference();

    const supported = ref(speech.isSupported());
    const voices = ref<SpeechVoice[]>(supported.value ? speech.voices() : []);
    const boundaries = ref(supported.value && speech.supportsWordBoundaries());
    const settled = ref(!supported.value || voices.value.length > 0);

    let unsubscribe: (() => void) | null = null;
    let settleTimer: number | null = null;

    function refresh(): void {
        supported.value = speech.isSupported();
        voices.value = supported.value ? speech.voices() : [];
        boundaries.value = supported.value && speech.supportsWordBoundaries();
        settled.value =
            settled.value || !supported.value || voices.value.length > 0;
    }

    onMounted(() => {
        refresh();
        unsubscribe = speech.subscribe(refresh);

        // A device with no voices may never announce the list; after a moment
        // its silence is an answer, and the explanation can be shown.
        settleTimer = window.setTimeout(() => {
            settled.value = true;
            settleTimer = null;
        }, 1200);
    });

    onBeforeUnmount(() => {
        unsubscribe?.();
        unsubscribe = null;

        if (settleTimer !== null) {
            window.clearTimeout(settleTimer);
            settleTimer = null;
        }
    });

    refresh();

    const english = computed(() => englishVoices(voices.value));
    const resolution = computed(() =>
        resolveVoice(voices.value, voiceId.value),
    );
    const voice = computed(() => resolution.value.voice);
    const fallbackNotice = computed(() => resolution.value.fallbackNotice);
    const hasVoiceChoice = computed(() => voicesOfferChoice(voices.value));
    const available = computed(() => supported.value && voice.value !== null);
    const reason = computed(() => {
        if (!supported.value) {
            return 'This browser cannot read text aloud.';
        }

        if (voice.value === null) {
            return 'No English voice is installed on this device.';
        }

        return '';
    });

    return {
        supported,
        voices,
        englishVoices: english,
        voice,
        fallbackNotice,
        hasVoiceChoice,
        available,
        boundaries,
        settled,
        reason,
    };
}
