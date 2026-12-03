import { watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useVoicePreference } from '@/composables/useVoicePreference';
import type { ReadAloudPreferencePayload } from '@/composables/useVoicePreference';

/**
 * Keep the shared read-aloud choice in step with the preference the server
 * sent with the page.
 *
 * The layout calls this once so every screen sees the same voice and speed. A
 * page mounted on its own in a test has no shared props, and the call is a
 * no-op there.
 */
export function useReadAloudPreferenceSync(): void {
    const page = usePage();
    const { sync } = useVoicePreference();

    watch(
        () =>
            (
                page.props as
                    | { read_aloud?: ReadAloudPreferencePayload }
                    | undefined
            )?.read_aloud,
        (payload) => {
            sync(payload);
        },
        { immediate: true, deep: true },
    );
}
