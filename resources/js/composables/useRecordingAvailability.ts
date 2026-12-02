import { computed, onMounted, ref } from 'vue';
import { getRecorder } from '@/lib/recording';

/**
 * What recording can do on this device right now.
 *
 * Support, a secure context, and a view of the microphone come from the
 * recording contract, so no screen has to know which adapter is behind it.
 * The adapter is asked at each use, never captured, and an unavailable reason
 * is always plain language, never a dead button.
 */
export function useRecordingAvailability() {
    const supported = computed(() => getRecorder().isSupported());
    const secure = computed(() => getRecorder().isSecureContext());
    const microphone = computed(() => getRecorder().hasMicrophone());
    const settled = ref(false);

    onMounted(() => {
        settled.value = true;
    });

    const available = computed(
        () => supported.value && secure.value && microphone.value,
    );

    const reason = computed(() => {
        if (!supported.value) {
            return 'This browser cannot record audio.';
        }

        if (!secure.value) {
            return 'Recording needs a secure (HTTPS) address, so it is unavailable on this page.';
        }

        if (!microphone.value) {
            return 'No microphone was found on this device.';
        }

        return '';
    });

    return {
        supported,
        secure,
        microphone,
        settled,
        available,
        reason,
    };
}
